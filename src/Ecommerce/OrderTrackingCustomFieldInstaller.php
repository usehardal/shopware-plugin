<?php declare(strict_types=1);

namespace Hardal\Analytics\Ecommerce;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;

final class OrderTrackingCustomFieldInstaller
{
    public function __construct(
        private readonly EntityRepository $customFieldSets,
        private readonly OrderTrackingCustomField $fields,
    ) {
    }

    public function ensure(Context $context): void
    {
        if ($this->findId($context) !== null) {
            return;
        }

        $this->customFieldSets->create([$this->fields->definition()], $context);
    }

    public function remove(Context $context): void
    {
        $id = $this->findId($context);
        if ($id === null) {
            return;
        }

        $this->customFieldSets->delete([['id' => $id]], $context);
    }

    private function findId(Context $context): ?string
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('name', OrderTrackingCustomField::SET_NAME));
        $existing = $this->customFieldSets->search($criteria, $context)->first();
        if ($existing === null) {
            return null;
        }

        $id = $existing->getId();

        return $id !== '' ? $id : null;
    }
}
