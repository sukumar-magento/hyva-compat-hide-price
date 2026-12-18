# Mage2Expert Hide Price – Hyvä Compatibility

Makes [Mage2Expert Hide Price](https://magentoexpert.co.in/extensions/hide-price.html) work on stores that use
the [Hyvä Theme](https://www.hyva.io/).

The base module stays responsible for all features and rules: which products, categories, customer groups and
pages hide the price, the replacement text, the Call To Action button, admin settings and APIs. On Luma the base
module uses its own catalog templates. Hyvä renders the catalog with its own templates, so this module applies
the base module's decision to Hyvä's output instead. No RequireJS is loaded on Hyvä pages.

## Requirements

- Magento Open Source / Adobe Commerce 2.4.4 or later, PHP 8.1 – 8.5
- [Mage2Expert Hide Price](https://magentoexpert.co.in/extensions/hide-price.html)
  (`mage2expert/module-hide-price`) 1.x
- Hyvä Theme with `hyva-themes/magento2-compat-module-fallback`

## Installation

```bash
composer require mage2expert/hyva-compat-hide-price
bin/magento setup:upgrade
bin/magento setup:di:compile          # production mode
bin/magento hyva:config:generate
```

Then rebuild your Hyvä theme's CSS so the module's styles are included:

```bash
cd app/design/frontend/<Vendor>/<theme>/web/tailwind
npm run build
```

In production mode, finish with `bin/magento setup:static-content:deploy` and `bin/magento cache:flush`.

## What it supports on Hyvä

For products whose price is hidden by the base module:

- **Product page**: the price is replaced by the replacement text (e.g. "Call for Price"), the quantity field is
  removed and Add to Cart is replaced by the Call To Action button (e.g. "Contact Us for Price")
- **Product lists** (category, search results, CMS product widgets, related / up-sell / cross-sell sliders):
  replacement text instead of the price and the Call To Action button instead of Add to Cart
- **Compare page** and **wish list page**: replacement text and the Call To Action button instead of
  Add to Cart (and the wish list quantity field)
- The "price hidden" label styles of the base module

Products whose price is not hidden, customer groups that are not selected and disabled pages keep Hyvä's
normal price and Add to Cart.

## How it works

The base module hides prices in Magento's price renderer on every theme. For the parts Hyvä renders itself
(product page price, quantity and Add to Cart, Add to Cart buttons in product lists, on the compare page and the
wish list), this module replaces the HTML of those Hyvä elements when the base module says the product's price is
hidden. Luma themes keep using the base module unchanged.

## Support

Magento Expert – <https://magentoexpert.co.in> – sukumargorai@gmail.com
