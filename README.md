# zenX Box Packer

Packs the cart into your own boxes by size and weight.

## Set up
1. Copy `ZenxBoxPacker` into `zc_plugins/`, then install it in Plugin Manager.
2. Admin > Modules > zenX Box Packer: add your boxes.
3. Enter length, width, height and weight on your products.
4. Configuration > zenX Box Packer: turn it on.

## What each carrier module gets
- UPS (upsoauth): every box with its own size and weight.
- USPS (USPSr): the box count, average weight, and the largest box size.
- FedEx (fedexrest): the box count and average weight. That module sends no sizes.
- Zen Cart's own weight-based modules: the box count and average weight.

While the packer handles a cart, Zen Cart's tare and maximum box weight settings are
replaced by your box weights. If any item has no size, the packer steps aside.
