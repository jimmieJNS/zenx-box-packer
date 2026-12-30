<?php
/**
 * zenX Box Packer: your boxes, and a try-it tool.
 * @license GNU General Public License V2.0
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}
require 'includes/application_top.php';
require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxPacker.php';

$table = DB_PREFIX . 'zenx_packer_boxes';
$action = $_POST['action'] ?? '';
if ($action === 'save') {
    $data = [];
    foreach (['length', 'width', 'height', 'max_weight', 'empty_weight'] as $field) {
        $data[$field] = max(0, (float)($_POST[$field] ?? 0));
    }
    $data['title'] = substr(trim((string)($_POST['title'] ?? '')), 0, 64);
    $data['status'] = empty($_POST['status']) ? 0 : 1;
    $id = (int)($_POST['box_id'] ?? 0);
    if ($data['title'] === '' || min($data['length'], $data['width'], $data['height']) <= 0) {
        $messageStack->add_session('A box needs a name, length, width and height.', 'error');
    } else {
        zen_db_perform($table, $data, $id > 0 ? 'update' : 'insert', $id > 0 ? 'box_id = ' . $id : '');
        $messageStack->add_session('Box saved.', 'success');
    }
    zen_redirect(zen_href_link(FILENAME_ZENX_BOX_PACKER));
}
if ($action === 'delete') {
    $db->Execute("DELETE FROM $table WHERE box_id = " . (int)($_POST['box_id'] ?? 0));
    zen_redirect(zen_href_link(FILENAME_ZENX_BOX_PACKER));
}

// Carrier box sizes (inches, pounds), added switched off.
$presets = [
    'FedEx' => [['FedEx Small Box', 12.25, 10.9, 1.5, 20], ['FedEx Medium Box', 13.25, 11.5, 2.38, 20],
        ['FedEx Large Box', 17.5, 12.38, 3, 30], ['FedEx Large Box (deep)', 11.31, 8.75, 7.75, 30]],
    'UPS' => [['UPS Express Box Small', 13, 11, 2, 0], ['UPS Express Box Medium', 15, 11, 3, 0],
        ['UPS Express Box Large', 18, 13, 3, 30]],
];
if ($action === 'preset' && isset($presets[$_POST['carrier'] ?? ''])) {
    $added = 0;
    foreach ($presets[$_POST['carrier']] as [$title, $length, $width, $height, $max]) {
        if ($db->Execute("SELECT box_id FROM $table WHERE title = '" . zen_db_input($title) . "'")->EOF) {
            zen_db_perform($table, ['title' => $title, 'length' => $length, 'width' => $width, 'height' => $height,
                'max_weight' => $max, 'empty_weight' => 0, 'status' => 0]);
            $added++;
        }
    }
    $messageStack->add_session($added . ' boxes added, switched off. Tick the ones you use and save each.', 'success');
    zen_redirect(zen_href_link(FILENAME_ZENX_BOX_PACKER));
}

$boxes = [];
foreach ($db->Execute("SELECT * FROM $table ORDER BY length * width * height") as $row) {
    $boxes[] = $row;
}
$unsized = $db->Execute('SELECT COUNT(*) AS n FROM ' . TABLE_PRODUCTS . ' WHERE products_status = 1 AND products_virtual = 0
    AND products_weight > 0 AND (IFNULL(products_length,0) <= 0 OR IFNULL(products_width,0) <= 0 OR IFNULL(products_height,0) <= 0)')->fields['n'];

$try = trim((string)($_GET['try'] ?? ''));
$packages = [];
$problem = '';
if ($try !== '') {
    $lines = [];
    foreach (explode(',', $try) as $part) {
        [$which, $qty] = array_pad(explode(':', trim($part)), 2, 1);
        $lines[] = ['id' => (int)$which, 'quantity' => max(1, (int)$qty)];
    }
    $missing = [];
    $items = ZenxPacker::items($lines, $missing);
    if ($missing !== []) {
        $problem = 'No size entered for product ID ' . implode(', ', $missing) . '. Checkout would use the normal weight rules.';
    } elseif (empty($items)) {
        $problem = 'Nothing to pack (check the IDs, weights and quantity).';
    } else {
        $packages = ZenxPacker::pack($items, ZenxPacker::boxes(), max(0, (float)ZENX_PACKER_PADDING));
    }
}
$fields = ['title' => 'Name', 'length' => 'Length', 'width' => 'Width', 'height' => 'Height', 'max_weight' => 'Max weight (0 = none)', 'empty_weight' => 'Empty box weight'];
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid">
  <h1>zenX Box Packer</h1>
  <p><?= ZENX_PACKER_ENABLED === 'true' ? 'The packer is on.' : 'The packer is off. Turn it on under Configuration &gt; zenX Box Packer.' ?>
     Use the same units as your products. Box sizes are inside sizes.</p>
<?php if ($unsized > 0) { ?>
  <p class="alert alert-warning"><?= (int)$unsized ?> active products with a weight have no length, width or height. A cart containing one of them uses the normal weight rules.</p>
<?php } ?>
  <h3>Your boxes</h3>
  <table class="table">
    <tr><?php foreach ($fields as $label) { ?><th><?= $label ?></th><?php } ?><th>In use</th><th></th></tr>
<?php foreach (array_merge($boxes, [['box_id' => 0, 'title' => '', 'length' => '', 'width' => '', 'height' => '', 'max_weight' => 0, 'empty_weight' => 0, 'status' => 1]]) as $box) {
    $form = 'box' . (int)$box['box_id']; ?>
    <tr>
<?php foreach ($fields as $name => $label) { ?>
      <td><?= zen_draw_input_field($name, $box[$name], 'class="form-control" form="' . $form . '" aria-label="' . $label . '"') ?></td>
<?php } ?>
      <td><input type="checkbox" name="status" value="1" form="<?= $form ?>"<?= $box['status'] ? ' checked' : '' ?>></td>
      <td>
        <?= zen_draw_form($form, FILENAME_ZENX_BOX_PACKER, '', 'post', 'id="' . $form . '"') . zen_draw_hidden_field('action', 'save') . zen_draw_hidden_field('box_id', $box['box_id']) ?>
          <button type="submit" class="btn btn-primary"><?= $box['box_id'] ? 'Save' : 'Add box' ?></button>
        </form>
<?php if ($box['box_id']) { ?>
        <?= zen_draw_form('del' . $box['box_id'], FILENAME_ZENX_BOX_PACKER) . zen_draw_hidden_field('action', 'delete') . zen_draw_hidden_field('box_id', $box['box_id']) ?>
          <button type="submit" class="btn btn-default">Delete</button>
        </form>
<?php } ?>
      </td>
    </tr>
<?php } ?>
  </table>
<?php foreach (array_keys($presets) as $carrier) { ?>
  <?= zen_draw_form('preset' . $carrier, FILENAME_ZENX_BOX_PACKER, '', 'post', 'style="display:inline"') . zen_draw_hidden_field('action', 'preset') . zen_draw_hidden_field('carrier', $carrier) ?>
    <button type="submit" class="btn btn-default">Add <?= $carrier ?> box sizes</button>
  </form>
<?php } ?>
  <p>Carrier boxes help decide how many packages you need. They do not get you a carrier's flat box price from the FedEx or UPS modules.</p>
  <h3>Try it</h3>
  <?= zen_draw_form('try', FILENAME_ZENX_BOX_PACKER, '', 'get', 'class="form-inline"') . zen_hide_session_id() . zen_draw_hidden_field('cmd', FILENAME_ZENX_BOX_PACKER) ?>
    <label>Product ID:quantity <?= zen_draw_input_field('try', $try, 'class="form-control" placeholder="3:4, 7:1"') ?></label>
    <button type="submit" class="btn btn-default">Pack</button>
  </form>
<?php if ($problem !== '') { ?><p class="alert alert-warning"><?= zen_output_string_protected($problem) ?></p><?php } ?>
<?php if ($packages !== []) { ?>
  <p>USPS flat rate:
<?php foreach (['Small Flat Rate Box', 'Medium Flat Rate Box', 'Large Flat Rate Box', 'Flat Rate Envelope', 'Legal Flat Rate Envelope'] as $name) {
    $n = ZenxPacker::flatCount('Priority Mail ' . $name, $items, max(0, (float)ZENX_PACKER_PADDING)); ?>
    <br><?= $name . ': ' . ($n ? $n . ' needed' : 'not offered') ?>
<?php } ?>
  </p>
  <p><?= count($packages) ?> package(s):</p>
  <ul>
<?php foreach ($packages as $p) { ?>
    <li><?= zen_output_string_protected(($p['title'] !== '' ? $p['title'] : 'Own box') . ': ' . (float)$p['length'] . ' x ' . (float)$p['width'] . ' x ' . (float)$p['height'] . ', ' . round($p['weight'], 2) . ' weight, ' . $p['items'] . ' item(s)') ?></li>
<?php } ?>
  </ul>
<?php } ?>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
