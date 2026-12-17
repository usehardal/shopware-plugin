<?php declare(strict_types=1);

namespace Hardal\Analytics\Ecommerce;

use Shopware\Core\Content\Category\Service\CategoryBreadcrumbBuilder;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Content\Seo\MainCategory\MainCategoryCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\Service\ResetInterface;

/**
 * One category path per product, whatever page the product is seen on: the category Shopware picks
 * for the product's breadcrumb (its main category, otherwise its first category in this sales
 * channel), named below the sales channel's root category, as the Storefront breadcrumb shows it.
 */
final class ProductCategoryPath implements ResetInterface
{
    /**
     * @var array<string, list<string>>
     */
    private array $paths = [];

    public function __construct(
        private readonly CategoryBreadcrumbBuilder $breadcrumbs,
        private readonly EntityRepository $mainCategories,
    ) {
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
            $category = $this->breadcrumbs->getProductSeoCategory($this->withOwnMainCategories($product, $context), $context);
            $breadcrumb = $category === null ? null : $this->breadcrumbs->build($category, $context->getSalesChannel());
        } catch (\Throwable) {
            return [];
        }

        $names = [];
        foreach ($breadcrumb ?? [] as $name) {
            $name = trim((string) $name);
            if ($name !== '') {
                $names[] = $name;
            }
        }

        return array_slice($names, 0, 3);
    }

    /**
     * Shopware's product page loads the product's own main categories and lists, carts and orders do
     * not. Without them the breadcrumb builder uses the parent's, so a variant with its own SEO
     * category would get a different path on those pages than on its product page.
     */
    private function withOwnMainCategories(ProductEntity $product, SalesChannelContext $context): ProductEntity
    {
        if ($product->getMainCategories() !== null || $product->getParentId() === null) {
            return $product;
        }

        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('productId', $product->getId()));
        $mainCategories = $this->mainCategories->search($criteria, $context->getContext())->getEntities();
        if (!$mainCategories instanceof MainCategoryCollection) {
            return $product;
        }

        $copy = clone $product;
        $copy->setMainCategories($mainCategories);

        return $copy;
    }
}
