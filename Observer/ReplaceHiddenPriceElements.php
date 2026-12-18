<?php
/**
 * Copyright © Mage2Expert. All rights reserved.
 */
declare(strict_types=1);

namespace Mage2Expert\HyvaCompatHidePrice\Observer;

use Hyva\Theme\Service\CurrentTheme;
use Hyva\Theme\ViewModel\CurrentProduct;
use Mage2Expert\HidePrice\Helper\Data as HidePriceHelper;
use Mage2Expert\HidePrice\ViewModel\HidePrice;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;

/**
 * Applies the base module's "hide price" decision to Hyvä's own catalog templates.
 *
 * On Luma the base module swaps the add to cart / quantity templates. Hyvä uses its own templates for these
 * elements (and renders the product page price without Magento's price renderer), so this observer replaces
 * the rendered HTML of those Hyvä blocks for products whose price the base module hides. Which products,
 * customer groups and pages are affected is decided by the base module only.
 */
class ReplaceHiddenPriceElements implements ObserverInterface
{
    private const CTA_TEMPLATE = 'Mage2Expert_HyvaCompatHidePrice::cta.phtml';

    /**
     * Hyvä block name => element it renders.
     */
    private const BLOCKS = [
        'product.info.price' => 'price',
        'product.info.bundle.price' => 'price',
        'product.info.quantity' => 'qty',
        'product.info.addtocart' => 'addtocart',
        'product_list_item' => 'list_item',
        'catalog.compare.list' => 'compare',
        'customer.wishlist.item.cart' => 'wishlist_item',
    ];

    /**
     * Add to cart button of Hyvä product list items (marked with data-addto="cart").
     */
    private const ADD_TO_CART_BUTTON = '#<button\b(?=[^>]*\bdata-addto="cart")[^>]*>.*?</button>#s';

    /**
     * Add to cart form of the Hyvä compare page; group 1 is the product id in the form action.
     */
    private const COMPARE_FORM = '#<form\s+data-role="tocart-form"\s+action="[^"]*/product/(\d+)/[^"]*"[^>]*>'
        . '.*?</form>#s';

    /**
     * Quantity / add to cart fieldset of a Hyvä wish list item (the item's other columns are kept).
     */
    private const WISHLIST_FIELDSET = '#<fieldset\b[^>]*\bclass="box-tocart\b[^"]*"[^>]*>.*?</fieldset>#s';

    /**
     * @var bool|null
     */
    private ?bool $isHyva = null;

    /**
     * @param CurrentTheme $currentTheme
     * @param CurrentProduct $currentProduct
     * @param HidePrice $hidePrice
     * @param HidePriceHelper $hidePriceHelper
     * @param ProductRepositoryInterface $productRepository
     * @param LayoutInterface $layout
     */
    public function __construct(
        private readonly CurrentTheme $currentTheme,
        private readonly CurrentProduct $currentProduct,
        private readonly HidePrice $hidePrice,
        private readonly HidePriceHelper $hidePriceHelper,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly LayoutInterface $layout
    ) {
    }

    /**
     * Replace price, quantity and add to cart output of hidden-price products on Hyvä themes.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        /** @var AbstractBlock $block */
        $block = $observer->getEvent()->getData('block');
        $element = self::BLOCKS[(string)$block->getNameInLayout()] ?? null;
        if ($element === null || !$this->hidePriceHelper->isEnabled() || !$this->isHyva()) {
            return;
        }

        /** @var DataObject $transport */
        $transport = $observer->getEvent()->getData('transport');
        $html = (string)$transport->getData('html');
        if ($html === '') {
            return;
        }

        $newHtml = match ($element) {
            'list_item' => $this->replaceListItem($block, $html),
            'compare' => $this->replaceCompareForms($html),
            'wishlist_item' => $this->replaceWishlistItem($block, $html),
            default => $this->replaceProductPageElement($block, $element, $html),
        };

        if ($newHtml !== $html) {
            $transport->setData('html', $newHtml);
        }
    }

    /**
     * Product page price, quantity and add to cart button.
     *
     * @param AbstractBlock $block
     * @param string $element
     * @param string $html
     * @return string
     */
    private function replaceProductPageElement(AbstractBlock $block, string $element, string $html): string
    {
        $product = $this->getProductPageProduct($block);
        if ($product === null || !$this->hidePrice->isHidden($product)) {
            return $html;
        }

        return match ($element) {
            'price' => $this->renderCta('price'),
            'addtocart' => $this->renderCta('button'),
            default => '',
        };
    }

    /**
     * Product list item (category, search, widgets, related / up-sell / cross-sell sliders).
     *
     * @param AbstractBlock $block
     * @param string $html
     * @return string
     */
    private function replaceListItem(AbstractBlock $block, string $html): string
    {
        $product = $block->getData('product');
        if (!$product instanceof ProductInterface || !$this->hidePrice->isHidden($product)) {
            return $html;
        }

        $cta = $this->renderCta('list');

        return (string)preg_replace_callback(self::ADD_TO_CART_BUTTON, static fn () => $cta, $html, 1);
    }

    /**
     * Compare page: one add to cart form per product.
     *
     * @param string $html
     * @return string
     */
    private function replaceCompareForms(string $html): string
    {
        return (string)preg_replace_callback(
            self::COMPARE_FORM,
            function (array $match): string {
                $product = $this->loadProduct((int)$match[1]);

                return $product !== null && $this->hidePrice->isHidden($product)
                    ? $this->renderCta('compare')
                    : $match[0];
            },
            $html
        );
    }

    /**
     * Wish list page: quantity and add to cart of an item.
     *
     * @param AbstractBlock $block
     * @param string $html
     * @return string
     */
    private function replaceWishlistItem(AbstractBlock $block, string $html): string
    {
        $item = $block->getData('item');
        $product = $item instanceof DataObject ? $item->getData('product') : null;
        if (!$product instanceof ProductInterface || !$this->hidePrice->isHidden($product)) {
            return $html;
        }

        $cta = '<fieldset class="box-tocart mt-4 pt-4 border-t border-gray-300 mb-2">'
            . $this->renderCta('wishlist') . '</fieldset>';

        return (string)preg_replace_callback(self::WISHLIST_FIELDSET, static fn () => $cta, $html, 1);
    }

    /**
     * Render the Call To Action / replacement text template.
     *
     * @param string $context price|button|list|compare|wishlist
     * @return string
     */
    private function renderCta(string $context): string
    {
        /** @var Template $ctaBlock */
        $ctaBlock = $this->layout->createBlock(Template::class);

        return (string)$ctaBlock->setTemplate(self::CTA_TEMPLATE)
            ->setData('context', $context)
            ->setData('hide_price_view_model', $this->hidePrice)
            ->setData('replacement_text', $this->hidePriceHelper->getReplacementText())
            ->toHtml();
    }

    /**
     * Product of the current product page.
     *
     * @param AbstractBlock $block
     * @return ProductInterface|null
     */
    private function getProductPageProduct(AbstractBlock $block): ?ProductInterface
    {
        $product = $block->getData('product');
        if ($product instanceof ProductInterface) {
            return $product;
        }
        if (method_exists($block, 'getProduct')) {
            $product = $block->getProduct();
            if ($product instanceof ProductInterface) {
                return $product;
            }
        }

        return $this->currentProduct->exists() ? $this->currentProduct->get() : null;
    }

    /**
     * Load a product with all attributes, as needed by the base module's rules.
     *
     * @param int $productId
     * @return ProductInterface|null
     */
    private function loadProduct(int $productId): ?ProductInterface
    {
        try {
            return $this->productRepository->getById($productId);
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    /**
     * Whether the current theme is a Hyvä theme (cached per request).
     *
     * @return bool
     */
    private function isHyva(): bool
    {
        return $this->isHyva ??= $this->currentTheme->isHyva();
    }
}
