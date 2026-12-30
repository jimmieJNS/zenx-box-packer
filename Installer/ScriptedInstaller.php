<?php
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    protected function executeInstall()
    {
        $this->executeInstallerSql('CREATE TABLE IF NOT EXISTS ' . DB_PREFIX . 'zenx_packer_boxes (
            box_id int NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title varchar(64) NOT NULL,
            length decimal(8,2) NOT NULL, width decimal(8,2) NOT NULL, height decimal(8,2) NOT NULL,
            max_weight decimal(8,2) NOT NULL DEFAULT 0, empty_weight decimal(8,2) NOT NULL DEFAULT 0,
            status tinyint NOT NULL DEFAULT 1)');

        $group = $this->getOrCreateConfigGroupId('zenX Box Packer', 'zenX Box Packer settings');
        $this->addConfigurationKey('ZENX_PACKER_ENABLED', [
            'configuration_title' => 'Use Box Packer', 'configuration_value' => 'false',
            'configuration_description' => 'Turn on after you have added your boxes and product sizes.',
            'configuration_group_id' => $group, 'sort_order' => 1,
            'set_function' => 'zen_cfg_select_option([\'true\', \'false\'], ']);
        $this->addConfigurationKey('ZENX_PACKER_PADDING', [
            'configuration_title' => 'Padding', 'configuration_value' => '0',
            'configuration_description' => 'Space to leave on every side inside a box, in the same unit as your sizes.',
            'configuration_group_id' => $group, 'sort_order' => 2]);
        $this->addConfigurationKey('ZENX_PACKER_OWN_BOX', [
            'configuration_title' => 'Ships in its own box', 'configuration_value' => '',
            'configuration_description' => 'Optional extra list of model numbers, separated by commas. You can also just tick "Product Ships in Own Box" on the product itself.',
            'configuration_group_id' => $group, 'sort_order' => 3]);

        $this->addConfigurationKey('ZENX_PACKER_FLAT_RATE', [
            'configuration_title' => 'Check USPS flat rate', 'configuration_value' => 'true',
            'configuration_description' => 'Offer a Priority Mail flat-rate choice only when the items fit, priced by how many are needed. Needs sizes in inches and weights in pounds.',
            'configuration_group_id' => $group, 'sort_order' => 4,
            'set_function' => 'zen_cfg_select_option([\'true\', \'false\'], ']);
        $this->addConfigurationKey('ZENX_PACKER_ENVELOPE_DEPTH', [
            'configuration_title' => 'Flat rate envelope thickness', 'configuration_value' => '0',
            'configuration_description' => 'Thickest item, in inches, you are willing to put in a USPS envelope. 0 hides the envelope choices.',
            'configuration_group_id' => $group, 'sort_order' => 5]);
        if (!zen_page_key_exists('zenxBoxPacker')) {
            zen_register_admin_page('zenxBoxPacker', 'BOX_MODULES_ZENX_BOX_PACKER',
                'FILENAME_ZENX_BOX_PACKER', '', 'modules', 'Y');
        }
        if (!zen_page_key_exists('configZenxBoxPacker')) {
            zen_register_admin_page('configZenxBoxPacker', 'BOX_CONFIGURATION_ZENX_BOX_PACKER',
                'FILENAME_CONFIGURATION', 'gID=' . $group, 'configuration', 'Y');
        }
        global $db;
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'zenxBoxPacker'), (1, 'configZenxBoxPacker')");
        return true;
    }

    protected function executeUpgrade($oldVersion)
    {
        $result = $this->executeInstall();
        global $db;
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_description = 'Optional extra list of model numbers, separated by commas. You can also just tick \"Product Ships in Own Box\" on the product itself.' WHERE configuration_key = 'ZENX_PACKER_OWN_BOX'");
        return $result;
    }

    protected function executeUninstall()
    {
        zen_deregister_admin_pages(['zenxBoxPacker', 'configZenxBoxPacker']);
        $this->deleteConfigurationKeys(['ZENX_PACKER_ENABLED', 'ZENX_PACKER_PADDING', 'ZENX_PACKER_OWN_BOX', 'ZENX_PACKER_FLAT_RATE', 'ZENX_PACKER_ENVELOPE_DEPTH']);
        $this->deleteConfigurationGroup('zenX Box Packer');
        return true;
    }
}
