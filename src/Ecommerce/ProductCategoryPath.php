<?php declare(strict_types=1);

namespace Hardal\Analytics\Ecommerce;

use Shopware\Core\Content\Category\Service\CategoryBreadcrumbBuilder;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

/**
 * One category path per product, whatever page the product is seen on: the category Shopware picks
 * for the product's breadcrumb (its main category, otherwise its first category in this sales
 * channel), named below the sales channel's root category, as the Storefront breadcrumb shows it.
 */
final class ProductCategoryPath implements ResetInterface
{
    /** @var array<string, list<string>> */
    private array $paths = [];

    public function __construct(private readonly CategoryBreadcrumbBuilder $breadcrumbs)
    {
    }

    /**
     * @return list<string>
     */
    public function names(ProductEntity $product, SalesChannelContext $context): array
    {
        $key = $context->getSalesChannelId() . ':' . $context->getContext()->getLanguageId() . ':' . $product->getId();

        return $this->paths[$key] ??= $this->resolve($product, $context);
    }

    public function reset(): void
    {
        $this->paths = [];
    }

    /**
     * @return list<string>
     */
    private function resolve(ProductEntity $product, SalesChannelContext $context): array
    {
        try {
            $category = $this->breadcrumbs->getProductSeoCategory($product, $context);
            $breadcrumb = $category === null ? null : $this->breadcrumbs->build($category, $context->getSalesChannel());
        } catch (Throwable) {
            return [];
        }

        $names = [];
        foreach ($breadcrumb ?? [] as $name) {
            if (is_string($name) && trim($name) !== '') {
                $names[] = trim($name);
            }
        }

        return array_slice($names, 0, 3);
    }
}
