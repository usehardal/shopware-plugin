<?php declare(strict_types=1);

namespace Hardal\Analytics\Storefront\Cookie;

use Hardal\Analytics\Config\SalesChannelConfigResolver;
use Hardal\Analytics\Cookie\CookieDecorationPolicy;
use Hardal\Analytics\Storefront\StorefrontRequest;
use Shopware\Storefront\Framework\Cookie\CookieProviderInterface;
use Symfony\Component\HttpFoundation\RequestStack;

final class HardalCookieProvider implements CookieProviderInterface
{
    public function __construct(
        private readonly CookieProviderInterface $inner,
        private readonly RequestStack $requestStack,
        private readonly SalesChannelConfigResolver $resolver,
    ) {
    }

    public function getCookieGroups(): array
    {
        $groups = $this->inner->getCookieGroups();
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return $groups;
        }

        $storefront = StorefrontRequest::isStorefront($request->attributes->all());
        $config = null;
        $salesChannelId = $request->attributes->get('sw-sales-channel-id');
        if ($storefront && is_string($salesChannelId) && $salesChannelId !== '') {
            $config = $this->resolver->resolve($salesChannelId);
        }

        return (new CookieDecorationPolicy())->decorate($groups, $config, $storefront);
    }
}
