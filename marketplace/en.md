# OCN: Order gifts

## Short description

Offer one gift when the shopper spends enough on other products.

## Description

The shopper adds the gift using a link in the cart. A discount covers one unit when other items meet the threshold. All units of the gift product are excluded from the qualifying spend.

Requires OpenCart 4.1.0.4 and PHP 8.1 or later. Upload `ocn_gifts.ocmod.zip` through **Extensions → Installer**. Install the extension under **Order Totals**, then open **OCN → Order gifts**.

In the default store, choose an enabled product with no options and a minimum quantity of one. Set a pre-tax threshold in the base currency and enable the offer. Only one offer is available.

> You use this software at your own risk. The author accepts no liability whatsoever.
>
> If the cart falls below the threshold, the gift stays in the cart at its regular price. Explain this to shoppers and check totals after removing an item. Restoring settings may overwrite current values. Keep an independent backup of files and the database. Test on a staging store first. Apply changes to a live store only if you understand the consequences.

[Documentation in Russian](https://opencart.name/projects/ai-simple/modules/gifts) · [GitHub](https://github.com/ruOpenCart/ocn-gifts)
