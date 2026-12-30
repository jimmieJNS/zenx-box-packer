# zenX Box Packer v1.1.2

Packs the cart into your own boxes by size and weight.

## Set up
1. Copy `ZenxBoxPacker` into `zc_plugins/`, then install it in Plugin Manager.
2. Admin > Modules > zenX Box Packer: add your boxes.
3. Enter length, width, height and weight on your products.
4. Configuration > zenX Box Packer: turn it on.

## Items that ship in their own box
Tick **Product Ships in Own Box** on the product. Box Packer then gives each one its own package.
You can also list model numbers in the settings.

## What each carrier module gets
- UPS (upsoauth): every box with its own size and weight.
- USPS (USPSr): the box count, average weight, and the largest box size.
- FedEx (fedexrest): the box count and average weight. That module sends no sizes.
- Zen Cart's own weight-based modules: the box count and average weight.

While the packer handles a cart, Zen Cart's tare and maximum box weight settings are
replaced by your box weights. If any item has no size, the packer steps aside.

## USPS flat rate (USPSr)
A Priority Mail flat-rate choice shows only when the items fit, priced by how many packages they need.
Envelope choices stay hidden until you enter a thickness. Connect Local flat-rate choices are not checked.
If an item has no size, flat-rate choices are hidden.

## FedEx and UPS boxes
The buttons on the Box Packer page add their box sizes, switched off. Check the sizes against the
carrier's current supplies. The FedEx module sends no box type, so FedEx One Rate is not quoted.
UPS Express boxes apply to UPS air services; the UPS module's own Packaging Type setting decides the box type sent.

## Changelog
- v1.1.2 (2026-12-30): direct-access guards on every PHP file.
- v1.1.1 (2026-12-30): honors the product **Ships in Own Box** checkbox; the model list is an optional extra.
- v1.1.0 (2026-12-30): USPS flat-rate fit check and pricing; FedEx and UPS box sizes.
