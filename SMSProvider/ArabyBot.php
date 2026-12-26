<?php

/**
 * WhatsApp Reports, a plugin for Matomo.
 *
 * @link    https://github.com/arabybot/matomo-whatsapp
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\WhatsAppReports\SMSProvider;

use Exception;
use Piwik\Config;
use Piwik\Http;
use Piwik\Piwik;
use Piwik\Plugins\MobileMessaging\APIException;
use Piwik\Plugins\MobileMessaging\SMSProvider;

require_once PIWIK_INCLUDE_PATH . '/plugins/MobileMessaging/APIException.php';

/**
 * Sends Matomo's mobile messages as a WhatsApp template, through ArabyBot's public send API.
 */
class ArabyBot extends SMSProvider
{
    public const API = 'https://app.arabybot.com/api/v1';
    public const TEMPLATE = 'matomo_report';
    public const TIMEOUT = 20;
    public const TRIES = 3;

    /** WhatsApp refuses a message whose text passes 1,024 letters, the template's own words included. */
    public const TITLE_LENGTH = 100;
    public const TEXT_LENGTH = 800;

    public function getId()
    {
        return 'WhatsApp (ArabyBot)';
    }

    public function getDescription()
    {
        $link = static function ($address) {
            return ['<a target="_blank" rel="noreferrer noopener" href="' . $address . '">', '</a>'];
        };
        $steps = [
            Piwik::translate('WhatsAppReports_StepKey', $link('https://arabybot.com/integrations/matomo')),
            Piwik::translate('WhatsAppReports_StepTemplate', ['<code>' . self::TEMPLATE . '</code>', '<code>{{1}}</code>', '<code>{{2}}</code>']),
            Piwik::translate('WhatsAppReports_StepPhone'),
        ];

        return '<p dir="auto">' . Piwik::translate('WhatsAppReports_About') . '</p><ul dir="auto"><li>' . implode('</li><li>', $steps) . '</li></ul><p dir="auto">'
            . Piwik::translate('WhatsAppReports_WhatIsSent') . '</p>';
    }

    /**
     * Matomo's form can only be saved when no field is empty.
     */
    public function getCredentialFields()
    {
        return [
            ['type' => 'password', 'name' => 'apiKey', 'title' => 'WhatsAppReports_Key'],
            ['type' => 'text', 'name' => 'from', 'title' => 'WhatsAppReports_From'],
            ['type' => 'text', 'name' => 'template', 'title' => 'WhatsAppReports_Template'],
            ['type' => 'text', 'name' => 'language', 'title' => 'WhatsAppReports_TemplateLanguage'],
        ];
    }

    /**
     * Checks the key and that the template is there and approved, before Matomo saves them.
     */
    public function verifyCredential($credentials)
    {
        if ($this->value($credentials, 'apiKey') === '') {
            throw new APIException(Piwik::translate('WhatsAppReports_NoKey'));
        }

        $from = $this->digits($this->value($credentials, 'from'));
        $answer = $this->call($credentials, 'GET', '/templates' . ($from === '' ? '' : '?from=' . $from));

        if ($answer['status'] !== 200) {
            throw new APIException($this->reason($answer));
        }

        $name = $this->template($credentials);
        $language = $this->language($credentials);
        $templates = isset($answer['body']['templates']) && is_array($answer['body']['templates']) ? $answer['body']['templates'] : [];

        foreach ($templates as $template) {
            if (($template['name'] ?? '') === $name && ($template['language'] ?? '') === $language) {
                if (($template['status'] ?? '') === 'APPROVED') {
                    return true;
                }

                throw new APIException(Piwik::translate('WhatsAppReports_TemplateNotApproved', [$name, $language]));
            }
        }

        throw new APIException(Piwik::translate('WhatsAppReports_TemplateMissing', [$name, $language]));
    }

    /**
     * WhatsApp has no prepaid credit: Meta bills the company's own account.
     */
    public function getCreditLeft($credentials)
    {
        $this->verifyCredential($credentials);

        return Piwik::translate('WhatsAppReports_Ready', [$this->template($credentials), $this->language($credentials)]);
    }

    public function sendSMS($credentials, $smsText, $phoneNumber, $from)
    {
        $message = [
            'to' => $this->digits($phoneNumber),
            'template' => $this->template($credentials),
            'language' => $this->language($credentials),
            'variables' => [
                $this->line($from, self::TITLE_LENGTH) ?: 'Matomo',
                $this->line($smsText, self::TEXT_LENGTH) ?: '-',
            ],
            // The same in every attempt, so a message is never sent twice.
            'reference' => 'matomo-' . bin2hex(random_bytes(12)),
        ];
        $number = $this->digits($this->value($credentials, 'from'));

        if ($number !== '') {
            $message['from'] = $number;
        }

        for ($try = 1; ; $try++) {
            $answer = $this->call($credentials, 'POST', '/messages/template', $message, $try === self::TRIES);

            // 202: WhatsApp did not say whether it took the message, so it is not sent again.
            if ($answer['status'] === 200 || $answer['status'] === 202) {
                return;
            }

            if ($try === self::TRIES || !in_array($answer['status'], [0, 429, 500, 503], true)) {
                throw new APIException($this->reason($answer));
            }

            sleep(2 * $try);
        }
    }

    /**
     * @return array{status: int, body: array}
     */
    private function call($credentials, $method, $path, $message = null, $last = true)
    {
        $headers = ['Authorization: Bearer ' . $this->value($credentials, 'apiKey'), 'Accept: application/json'];

        if ($message !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        try {
            $answer = Http::sendHttpRequestBy(
                Http::getTransportMethod(),
                $this->address() . $path,
                self::TIMEOUT,
                null,
                null,
                null,
                0,
                false,
                false,
                false,
                true,
                $method,
                null,
                null,
                $message === null ? null : json_encode($message, JSON_UNESCAPED_UNICODE),
                $headers
            );
        } catch (Exception $e) {
            if ($last) {
                throw new APIException(Piwik::translate('WhatsAppReports_NotReached'));
            }

            return ['status' => 0, 'body' => []];
        }

        $body = json_decode(is_array($answer) && isset($answer['data']) ? (string) $answer['data'] : '', true);

        return ['status' => (int) ($answer['status'] ?? 0), 'body' => is_array($body) ? $body : []];
    }

    private function reason(array $answer)
    {
        $text = $answer['body']['message_en'] ?? $answer['body']['message'] ?? $answer['body']['error_code'] ?? '';

        return trim('ArabyBot: HTTP ' . $answer['status'] . '. ' . $this->line(is_scalar($text) ? (string) $text : '', 300));
    }

    /**
     * Another address is only for tests: [WhatsAppReports] api = "…" in config.ini.php.
     */
    private function address()
    {
        $settings = Config::getInstance()->WhatsAppReports;

        return rtrim(is_array($settings) && !empty($settings['api']) ? $settings['api'] : self::API, '/');
    }

    private function template($credentials)
    {
        return $this->value($credentials, 'template') ?: self::TEMPLATE;
    }

    private function language($credentials)
    {
        return $this->value($credentials, 'language') ?: 'en';
    }

    private function value($credentials, $name)
    {
        return is_array($credentials) && isset($credentials[$name]) ? trim((string) $credentials[$name]) : '';
    }

    private function digits($number)
    {
        return ltrim((string) preg_replace('/\D/', '', $number), '0');
    }

    /**
     * A template's variable takes one line, without tabs or runs of spaces.
     */
    private function line($text, $most)
    {
        $text = html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) > $most ? rtrim(mb_substr($text, 0, $most - 1)) . '…' : $text;
    }
}
