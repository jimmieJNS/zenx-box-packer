<?php
/**
 * zenX Box Packer observer: hands the packed boxes to the shipping modules.
 * @license GNU General Public License V2.0
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}
require_once __DIR__ . '/../ZenxPacker.php';

class zcObserverZenxBoxPacker extends base
{
    public function __construct()
    {
        $this->attach($this, [
            'NOTIFY_SHIPPING_MODULE_CALCULATE_BOXES_AND_TARE',
            'NOTIFY_SHIPPING_USPS_BEFORE_GETQUOTE',
            'NOTIFY_SHIPPING_UPSOAUTH_RATE_REQUEST',
            'NOTIFY_USPS_UPDATE_OR_DISALLOW_TYPE',
        ]);
    }

    public function update(&$class, $eventID, $p1 = null, &$p2 = null, &$p3 = null, &$p4 = null, &$p5 = null)
    {
        // USPS flat rate: hide it when the items do not fit, else price
        // by the number of flat-rate packages ($p1 name, $p4 price).
        if ($eventID === 'NOTIFY_USPS_UPDATE_OR_DISALLOW_TYPE') {
            $count = ZenxPacker::flatCountForCart((string)$p1);
            if ($count === null) {
                return;
            }
            if ($count === 0) {
                $p2 = false;
                return;
            }
            // The module priced one per box of ours; reprice per flat-rate package.
            $ours = max(1, (int)($GLOBALS['shipping_num_boxes'] ?? 1));
            $key = stripos((string)$p1, 'International') !== false ? 'MODULE_SHIPPING_USPSR_HANDLING_INTL' : 'MODULE_SHIPPING_USPSR_HANDLING_DOMESTIC';
            $fee = defined($key) ? (float)constant($key) : 0.0;
            $perBox = defined('MODULE_SHIPPING_USPSR_HANDLING_METHOD') && MODULE_SHIPPING_USPSR_HANDLING_METHOD === 'Box';
            $once = $perBox ? 0.0 : $fee;
            $p4 = round(($p4 - $once) / $ours * $count + $once, 2);
            if ($count > 1) {
                $p3 .= ' (' . $count . ' flat rate packages)';
            }
            return;
        }

        $packages = ZenxPacker::forCart();
        if ($packages === []) {
            return;
        }
        $total = array_sum(array_column($packages, 'weight'));

        // All modules: number of boxes ($p5) and average box weight ($p3).
        if ($eventID === 'NOTIFY_SHIPPING_MODULE_CALCULATE_BOXES_AND_TARE') {
            $p5 = count($packages);
            $p3 = $total / count($packages);
            $_SESSION['shipping_weight'] = $p3;
            return;
        }

        // USPS (USPSr) rates one box size: use the largest.
        if ($eventID === 'NOTIFY_SHIPPING_USPS_BEFORE_GETQUOTE') {
            if (is_array($p5)) {
                usort($packages, static fn($a, $b) => $b['length'] * $b['width'] * $b['height'] <=> $a['length'] * $a['width'] * $a['height']);
                $p5['pkg_length'] = $packages[0]['length'];
                $p5['pkg_width'] = $packages[0]['width'];
                $p5['pkg_height'] = $packages[0]['height'];
            }
            return;
        }

        // UPS (upsoauth) takes every box with its own size and weight.
        $template = $p2['RateRequest']['Shipment']['Package'][0] ?? null;
        if ($template === null || !isset($template['PackageWeight']['Weight'])) {
            return;
        }
        $unit = defined('MODULE_SHIPPING_UPSOAUTH_DIMENSION_UNIT') ? MODULE_SHIPPING_UPSOAUTH_DIMENSION_UNIT : 'IN';
        $list = [];
        foreach ($packages as $package) {
            $one = $template;
            $one['PackageWeight']['Weight'] = number_format(max(0.1, $package['weight']), 2, '.', '');
            $one['Dimensions'] = ['UnitOfMeasurement' => ['Code' => $unit],
                'Length' => number_format($package['length'], 2, '.', ''),
                'Width' => number_format($package['width'], 2, '.', ''),
                'Height' => number_format($package['height'], 2, '.', '')];
            $list[] = $one;
        }
        $p2['RateRequest']['Shipment']['Package'] = $list;
        if (isset($p2['RateRequest']['Shipment']['ShipmentTotalWeight']['Weight'])) {
            $p2['RateRequest']['Shipment']['ShipmentTotalWeight']['Weight'] = number_format($total, 2, '.', '');
        }
    }
}
