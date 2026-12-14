<?php declare(strict_types=1);

namespace Hardal\Analytics\Storefront;

use Hardal\Analytics\Ecommerce\IdentifyPayload;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerAddress\CustomerAddressEntity;
use Shopware\Core\Checkout\Customer\CustomerEntity;

final class CustomerIdentity
{
    /**
     * @return array{userId: string, traits: array<string, string>}|null
     */
    public function payload(CustomerEntity $customer): ?array
    {
        if ($customer->getGuest() === true) {
            return null;
        }

        $address = $customer->getActiveBillingAddress() ?? $customer->getDefaultBillingAddress();
        $traits = [
            'email' => (string) $customer->getEmail(),
            'firstName' => (string) $customer->getFirstName(),
            'lastName' => (string) $customer->getLastName(),
        ];
        if ($address instanceof CustomerAddressEntity) {
            $traits['phone'] = (string) $address->getPhoneNumber();
            $traits['city'] = (string) $address->getCity();
            $traits['zip'] = (string) $address->getZipcode();
            $state = $address->getCountryState();
            if ($state !== null) {
                $stateName = $state->getTranslation('name');
                $traits['state'] = is_string($stateName) && $stateName !== '' ? $stateName : (string) $state->getName();
            }
            $country = $address->getCountry();
            if ($country !== null) {
                $countryName = $country->getTranslation('name');
                $traits['country'] = is_string($countryName) && $countryName !== '' ? $countryName : (string) $country->getIso();
            }
        }

        return IdentifyPayload::fromValues($customer->getId(), $traits);
    }
}
