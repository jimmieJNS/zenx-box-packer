<?php
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

return [
    'pluginVersion' => 'v1.1.2',
    'pluginName' => 'zenX Box Packer',
    'pluginDescription' => 'Packs the cart into your own boxes by size and weight, and passes the box count to the USPS, UPS and FedEx shipping modules.',
    'pluginAuthor' => 'JNS Flooring and Supplies Inc.',
    'pluginId' => 0,
    'zcVersions' => ['v210', 'v211', 'v221', 'v222', 'v223'],
    'changelog' => 'v1.1.2 2026-12-30: direct-access guards on every PHP file. v1.1.1 2026-12-30: honors the product Ships in Own Box checkbox. v1.1.0 2026-12-30: USPS flat-rate fit check and pricing; FedEx and UPS box sizes. v1.0.2 2026-12-30: direct-access guard on the observer. v1.0.1: register Configuration > zenX Box Packer menu page (missing in v1.0.0, settings group existed but no menu entry)',
    'github_repo' => '',
    'pluginGroups' => [],
];
