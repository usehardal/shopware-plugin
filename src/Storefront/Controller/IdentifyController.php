<?php declare(strict_types=1);

namespace Hardal\Analytics\Storefront\Controller;

use Hardal\Analytics\Config\SalesChannelConfigResolver;
use Hardal\Analytics\Storefront\CustomerIdentity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class IdentifyController extends StorefrontController
{
    public function __construct(
        private readonly SalesChannelConfigResolver $resolver,
        private readonly CustomerIdentity $identity,
    ) {
    }

    public function identify(SalesChannelContext $context): Response
    {
        $config = $this->resolver->resolve($context->getSalesChannelId());
        $customer = $context->getCustomer();
        $payload = null;
        if ($config !== null && $config->identifyEnabled && $customer !== null) {
            $payload = $this->identity->payload($customer);
        }

        $status = $payload === null ? Response::HTTP_NO_CONTENT : Response::HTTP_OK;
        $response = new JsonResponse($payload, $status);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
