<?php

/**
 * WhatsApp Reports, a plugin for Matomo.
 *
 * @link    https://github.com/arabybot/matomo-whatsapp
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\WhatsAppReports;

class WhatsAppReports extends \Piwik\Plugin
{
    public function registerEvents()
    {
        return [
            'Translate.getClientSideTranslationKeys' => 'getClientSideTranslationKeys',
        ];
    }

    /**
     * The titles of the provider's fields are translated in the browser.
     */
    public function getClientSideTranslationKeys(&$keys)
    {
        foreach (['Key', 'Template', 'TemplateLanguage', 'From'] as $title) {
            $keys[] = 'WhatsAppReports_' . $title;
        }
    }
}
