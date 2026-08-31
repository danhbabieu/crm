<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Support\Arr;

class CustomerService
{
    public function __construct(private readonly PhoneNormalizer $phones) {}

    /** @return array{customer: Customer, created: bool} */
    public function findOrCreate(User $actor, string $name, string $phone, ?string $notes = null): array
    {
        $normalized = $this->phones->normalize($phone);
        $customer = Customer::query()->firstOrCreate(
            ['normalized_phone' => $normalized],
            ['name' => $name, 'phone' => $phone, 'notes' => $notes],
        );

        return ['customer' => $customer->load('addresses'), 'created' => $customer->wasRecentlyCreated];
    }

    /** @param array<string, mixed> $attributes */
    public function addAddress(Customer $customer, array $attributes): CustomerAddress
    {
        $attributes['phone'] = $this->phones->normalize((string) $attributes['phone']);

        return $customer->addresses()->create(Arr::only($attributes, [
            'label', 'recipient_name', 'phone', 'address_line', 'ward', 'district', 'province',
        ]));
    }
}
