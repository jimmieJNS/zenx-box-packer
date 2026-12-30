<?php
/**
 * zenX Box Packer observer: hands the packed boxes to the shipping modules.
 * @license GNU General Public License V2.0
 */
require_once __DIR__ . '/../ZenxPacker.php';

class zcObserverZenxBoxPacker extends base
{
    public function __construct()
    {
        $this->attach($this, [
            'NOTIFY_SHIPPING_MODULE_CALCULATE_BOXES_AND_TARE',
            'NOTIFY_SHIPPING_USPS_BEFORE_GETQUOTE',
            'NOTIFY_SHIPPING_UPSOAUTH_RATE_REQUEST',
        ]);
    }

    public function update(&$class, $eventID, $p1 = null, &$p2 = null, &$p3 = null, &$p4 = null, &$p5 = null)
    {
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
