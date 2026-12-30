<?php
/**
 * zenX Box Packer: puts cart items into the boxes you actually have.
 * @license GNU General Public License V2.0
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}
class ZenxPacker
{
    public const MAX_UNITS = 600;

    public static function boxes(): array
    {
        global $db;
        $out = [];
        $rows = $db->Execute('SELECT * FROM ' . DB_PREFIX . 'zenx_packer_boxes WHERE status = 1 ORDER BY length * width * height');
        foreach ($rows as $row) {
            $out[] = $row;
        }
        return $out;
    }

    /**
     * Items for [products_id/prid => quantity] lines. Returns null when an
     * item has no size, so the caller can leave the normal weights alone.
     */
    public static function items(array $lines, array &$missing = []): ?array
    {
        global $db;
        $own = array_filter(array_map('trim', explode(',', strtolower((string)(defined('ZENX_PACKER_OWN_BOX') ? ZENX_PACKER_OWN_BOX : '')))));
        $items = [];
        foreach ($lines as $line) {
            $p = $db->Execute('SELECT * FROM ' . TABLE_PRODUCTS . ' WHERE products_id = ' . (int)$line['id']);
            if ($p->EOF || (int)$p->fields['products_virtual'] === 1 || (int)$p->fields['product_is_always_free_shipping'] === 1) {
                continue;
            }
            $weight = (float)($line['weight'] ?? $p->fields['products_weight']);
            $dims = [(float)$p->fields['products_length'], (float)$p->fields['products_width'], (float)$p->fields['products_height']];
            if ($weight <= 0) {
                continue;
            }
            if (min($dims) <= 0) {
                $missing[] = (int)$line['id'];
                continue;
            }
            $quantity = (int)ceil((float)$line['quantity']);
            if (count($items) + $quantity > self::MAX_UNITS) {
                return null;
            }
            // The product's own "Ships in Own Box" checkbox (older Zen Cart
            // calls the column products_ready_to_ship), or the model list.
            $ships_alone = !empty($p->fields['product_ships_in_own_box'] ?? $p->fields['products_ready_to_ship'] ?? 0)
                || in_array(strtolower((string)$p->fields['products_model']), $own, true);
            for ($i = 0; $i < $quantity; $i++) {
                $items[] = ['dims' => $dims, 'weight' => $weight, 'own' => $ships_alone];
            }
        }
        return $missing === [] ? $items : null;
    }

    /** Smallest box that holds the group, or null. */
    private static function boxFor(array $group, array $boxes, float $padding): ?array
    {
        $units = array_column($group, 'dims');
        $weight = array_sum(array_column($group, 'weight'));
        foreach ($boxes as $box) {
            $inside = [$box['length'] - 2 * $padding, $box['width'] - 2 * $padding, $box['height'] - 2 * $padding];
            rsort($inside);
            if (min($inside) <= 0 || ($box['max_weight'] > 0 && $weight + $box['empty_weight'] > $box['max_weight'])) {
                continue;
            }
            if (self::contentsPackInto($units, $inside)) {
                return $box;
            }
        }
        return null;
    }

    private static function alone(array $item): array
    {
        $dims = $item['dims'];
        rsort($dims);
        return ['title' => '', 'length' => $dims[0], 'width' => $dims[1], 'height' => $dims[2],
            'weight' => $item['weight'], 'items' => 1];
    }

    public static function pack(array $items, array $boxes, float $padding = 0.0): array
    {
        usort($items, static fn($a, $b) => array_product($b['dims']) <=> array_product($a['dims']));
        $packages = [];
        $groups = [];
        $full = [];
        foreach ($items as $item) {
            if ($item['own'] || self::boxFor([$item], $boxes, $padding) === null) {
                $packages[] = self::alone($item);
                continue;
            }
            $size = implode('x', $item['dims']) . 'x' . $item['weight'];
            foreach ($groups as $index => $group) {
                if (isset($full[$index][$size])) {
                    continue;
                }
                $try = array_merge($group, [$item]);
                if (self::boxFor($try, $boxes, $padding) !== null) {
                    $groups[$index] = $try;
                    continue 2;
                }
                $full[$index][$size] = true;
            }
            $groups[] = [$item];
        }
        foreach ($groups as $group) {
            $box = self::boxFor($group, $boxes, $padding);
            $packages[] = ['title' => (string)$box['title'], 'length' => (float)$box['length'],
                'width' => (float)$box['width'], 'height' => (float)$box['height'],
                'weight' => array_sum(array_column($group, 'weight')) + (float)$box['empty_weight'],
                'items' => count($group)];
        }
        return $packages;
    }

    /** Packages for the current cart, or [] to leave Zen Cart's numbers alone. */
    public static function forCart(): array
    {
        static $cache = [];
        if (!defined('ZENX_PACKER_ENABLED') || ZENX_PACKER_ENABLED !== 'true' || empty($_SESSION['cart'])) {
            return [];
        }
        $lines = $_SESSION['cart']->get_products();
        $key = md5(json_encode(array_map(static fn($l) => [$l['id'], $l['quantity']], $lines)));
        if (!isset($cache[$key])) {
            $boxes = self::boxes();
            $items = $boxes === [] ? null : self::items($lines);
            $cache[$key] = empty($items) ? [] : self::pack($items, $boxes, max(0, (float)ZENX_PACKER_PADDING));
        }
        return $cache[$key];
    }

    /** USPS flat-rate inside sizes in inches. Medium comes in two shapes. */
    private static function flatShapes(string $method): ?array
    {
        if (stripos($method, 'Priority Mail') !== 0 || stripos($method, 'Flat Rate') === false) {
            return null;
        }
        $intl = stripos($method, 'International') !== false;
        foreach ([
            'Small Flat Rate Box' => [[[8.625, 5.375, 1.625]], 4],
            'Medium Flat Rate Box' => [[[11, 8.5, 5.5], [13.625, 11.875, 3.375]], 20],
            'Large Flat Rate' => [[[12, 11.75, 5.5]], 20],
        ] as $name => [$shapes, $intlMax]) {
            if (stripos($method, $name) !== false) {
                return ['shapes' => $shapes, 'max' => $intl ? $intlMax : 70];
            }
        }
        foreach (['Legal Flat Rate Envelope' => [15, 9.5], 'Flat Rate Envelope' => [12.5, 9.5]] as $name => [$l, $w]) {
            if (stripos($method, $name) !== false) {
                // An envelope has no published depth. A thick item also uses up length and width.
                $d = defined('ZENX_PACKER_ENVELOPE_DEPTH') ? (float)ZENX_PACKER_ENVELOPE_DEPTH : 0.0;
                return ['shapes' => $d > 0 ? [[$l - $d, $w - $d, $d]] : [], 'max' => $intl ? 4 : 70];
            }
        }
        return ['shapes' => [], 'max' => 0];
    }

    /**
     * How many of a USPS flat-rate package the items need.
     * null = not a flat-rate method, 0 = the items cannot go in it.
     */
    public static function flatCount(string $method, ?array $items, float $padding = 0.0): ?int
    {
        $flat = self::flatShapes($method);
        if ($flat === null) {
            return null;
        }
        $best = 0;
        foreach (empty($items) ? [] : $flat['shapes'] as $shape) {
            $box = ['title' => 'flat', 'length' => $shape[0], 'width' => $shape[1], 'height' => $shape[2],
                'max_weight' => $flat['max'], 'empty_weight' => 0];
            $packages = self::pack($items, [$box], $padding);
            // A package without a title is an item that did not fit.
            if (in_array('', array_column($packages, 'title'), true)) {
                continue;
            }
            $best = $best === 0 ? count($packages) : min($best, count($packages));
        }
        return $best;
    }

    /** flatCount() for the current cart. null also when the check is off. */
    public static function flatCountForCart(string $method): ?int
    {
        if (!defined('ZENX_PACKER_ENABLED') || ZENX_PACKER_ENABLED !== 'true'
            || !defined('ZENX_PACKER_FLAT_RATE') || ZENX_PACKER_FLAT_RATE !== 'true'
            || empty($_SESSION['cart']) || self::flatShapes($method) === null) {
            return null;
        }
        return self::flatCount($method, self::items($_SESSION['cart']->get_products()), max(0, (float)ZENX_PACKER_PADDING));
    }

    // ---- Fit test (same method as zenX Elite Shipper) ----

    public static function contentsPackInto(
        array $units, array $container
    ): bool {
        $units = array_values(array_filter($units, static fn($u) =>
            is_array($u) && count($u) >= 3
            && min((float)$u[0], (float)$u[1], (float)$u[2]) > 0));
        if ($units === []) {
            return false;
        }
        // Partition searches re-test the same contents against
        // the same containers many times (identical units in
        // different subsets especially); cache by sorted unit
        // dimensions + container dimensions for this request.
        static $packCache = [];
        $cacheUnits = array_map(static function ($u) {
            $dims = [(float)$u[0], (float)$u[1], (float)$u[2]];
            sort($dims);
            return implode('x', array_map(
                static fn($d) => round($d, 4), $dims));
        }, $units);
        sort($cacheUnits);
        $cacheKey = implode(',', $cacheUnits) . '|'
            . implode('x', array_map(
                static fn($d) => round((float)$d, 4), $container));
        if (array_key_exists($cacheKey, $packCache)) {
            return $packCache[$cacheKey];
        }
        $result = self::contentsPackIntoUncached($units, $container);
        if (count($packCache) < 20000) {
            $packCache[$cacheKey] = $result;
        }
        return $result;
    }

    private static function contentsPackIntoUncached(
        array $units, array $container
    ): bool {
        $volume = 0.0;
        foreach ($units as $unit) {
            $volume += (float)$unit[0] * (float)$unit[1]
                * (float)$unit[2];
        }
        if ($volume > $container[0] * $container[1] * $container[2]
                + 0.001) {
            return false;
        }
        // Identical units in a uniform grid are the common
        // case (quantity of one product); if a grid fits, no
        // placement search is needed. Mixed orientations can
        // still fit when no grid does, so fall through then.
        $first = [(float)$units[0][0], (float)$units[0][1],
            (float)$units[0][2]];
        $identical = true;
        foreach ($units as $unit) {
            $dims = [(float)$unit[0], (float)$unit[1],
                (float)$unit[2]];
            $sortedFirst = $first;
            sort($dims);
            sort($sortedFirst);
            if ($dims !== $sortedFirst) {
                $identical = false;
                break;
            }
        }
        if ($identical) {
            foreach ([[0,1,2],[0,2,1],[1,0,2],[1,2,0],[2,0,1],
                    [2,1,0]] as $order) {
                $capacity = 1;
                for ($axis = 0; $axis < 3; $axis++) {
                    $capacity *= (int)floor(
                        ((float)$container[$axis] + 0.001)
                        / $first[$order[$axis]]);
                }
                if ($capacity >= count($units)) {
                    return true;
                }
            }
            if (count($units) === 1) {
                return false;
            }
        }
        usort($units, static fn($a, $b) =>
            ((float)$b[0] * (float)$b[1] * (float)$b[2])
            <=> ((float)$a[0] * (float)$a[1] * (float)$a[2]));
        $rotations = static function (array $unit): array {
            $dims = [(float)$unit[0], (float)$unit[1],
                (float)$unit[2]];
            $out = [];
            foreach ([[0,1,2],[0,2,1],[1,0,2],[1,2,0],[2,0,1],
                    [2,1,0]] as $order) {
                $rot = [$dims[$order[0]], $dims[$order[1]],
                    $dims[$order[2]]];
                $out[implode('x', $rot)] = $rot;
            }
            return array_values($out);
        };
        if (count($units) > 10) {
            // Exhaustive placement search explodes on large
            // identical-unit counts (proving a container does
            // NOT fit is the expensive direction) and would
            // hang checkout. Large contents use greedy
            // first-fit placement at candidate corner points;
            // uniform grids already returned true above.
            $placed = [];
            foreach ($units as $unit) {
                $points = [[0.0, 0.0, 0.0]];
                foreach ($placed as $box) {
                    $points[] = [$box[0] + $box[3], $box[1], $box[2]];
                    $points[] = [$box[0], $box[1] + $box[4], $box[2]];
                    $points[] = [$box[0], $box[1], $box[2] + $box[5]];
                }
                $done = false;
                foreach ($points as $point) {
                    foreach ($rotations($unit) as $rot) {
                        if ($point[0] + $rot[0] > $container[0] + 0.001
                            || $point[1] + $rot[1]
                                > $container[1] + 0.001
                            || $point[2] + $rot[2]
                                > $container[2] + 0.001) {
                            continue;
                        }
                        $overlap = false;
                        foreach ($placed as $box) {
                            if ($point[0] < $box[0] + $box[3] - 0.001
                                && $point[0] + $rot[0]
                                    > $box[0] + 0.001
                                && $point[1] < $box[1] + $box[4]
                                    - 0.001
                                && $point[1] + $rot[1]
                                    > $box[1] + 0.001
                                && $point[2] < $box[2] + $box[5]
                                    - 0.001
                                && $point[2] + $rot[2]
                                    > $box[2] + 0.001) {
                                $overlap = true;
                                break;
                            }
                        }
                        if (!$overlap) {
                            $placed[] = [$point[0], $point[1],
                                $point[2], $rot[0], $rot[1], $rot[2]];
                            $done = true;
                            break 2;
                        }
                    }
                }
                if (!$done) {
                    return false;
                }
            }
            return true;
        }
        $nodes = 0;
        $place = function (int $index, array $placed) use (
            &$place, $units, $container, $rotations, &$nodes
        ): bool {
            if ($index >= count($units)) {
                return true;
            }
            if (++$nodes > 30000) {
                return false;
            }
            $points = [[0.0, 0.0, 0.0]];
            foreach ($placed as $box) {
                $points[] = [$box[0] + $box[3], $box[1], $box[2]];
                $points[] = [$box[0], $box[1] + $box[4], $box[2]];
                $points[] = [$box[0], $box[1], $box[2] + $box[5]];
            }
            $seenPoints = [];
            foreach ($points as $point) {
                $pointKey = implode(',', $point);
                if (isset($seenPoints[$pointKey])) {
                    continue;
                }
                $seenPoints[$pointKey] = true;
                foreach ($rotations($units[$index]) as $rot) {
                    if ($point[0] + $rot[0] > $container[0] + 0.001
                        || $point[1] + $rot[1] > $container[1] + 0.001
                        || $point[2] + $rot[2] > $container[2] + 0.001) {
                        continue;
                    }
                    $overlap = false;
                    foreach ($placed as $box) {
                        if ($point[0] < $box[0] + $box[3] - 0.001
                            && $point[0] + $rot[0] > $box[0] + 0.001
                            && $point[1] < $box[1] + $box[4] - 0.001
                            && $point[1] + $rot[1] > $box[1] + 0.001
                            && $point[2] < $box[2] + $box[5] - 0.001
                            && $point[2] + $rot[2] > $box[2] + 0.001) {
                            $overlap = true;
                            break;
                        }
                    }
                    if ($overlap) {
                        continue;
                    }
                    $placed[] = [$point[0], $point[1], $point[2],
                        $rot[0], $rot[1], $rot[2]];
                    if ($place($index + 1, $placed)) {
                        return true;
                    }
                    array_pop($placed);
                    if ($nodes > 30000) {
                        return false;
                    }
                }
            }
            return false;
        };
        return $place(0, []);
    }
}
