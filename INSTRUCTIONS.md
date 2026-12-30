# zenX Box Packer v1.1.2 — Instructions

Packs the cart into your own boxes by size and weight, and passes the box
count to the USPS, UPS and FedEx shipping modules.

## Install / upgrade
1. Copy the `ZenxBoxPacker` folder into `zc_plugins/` so the version folder
   sits at `zc_plugins/ZenxBoxPacker/v1.1.2/`.
2. Admin > Tools > Plugin Manager: install or upgrade **zenX Box Packer**.
   Upgrading keeps your boxes and settings.
3. Admin > Modules > zenX Box Packer: add your boxes.
4. Enter length, width, height and weight on your products.
5. Configuration > zenX Box Packer: turn **Use Box Packer** on when ready.
   It installs switched off.

## Items that ship in their own box
Tick **Product Ships in Own Box** on the product; each one gets its own
package. You can also list model numbers in the settings as an extra.

## Notes
- If any item has no size, the packer steps aside and normal shipping
  weights apply.
- While the packer handles a cart, Zen Cart's tare and maximum box weight
  settings are replaced by your box weights.
- See README.md for carrier details (USPS flat rate, FedEx and UPS boxes).

## Changelog
- v1.1.2 (2026-12-30): direct-access guards on every PHP file.
- v1.1.1 (2026-12-30): honors the product Ships in Own Box checkbox.
- v1.1.0 (2026-12-30): USPS flat-rate fit check and pricing; FedEx and UPS box sizes.
