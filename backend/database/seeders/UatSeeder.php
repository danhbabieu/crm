<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Delivery;
use App\Models\FundEntry;
use App\Models\Lot;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class UatSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);

        $users = collect([
            'owner' => ['Chủ UAT', 'owner.uat@example.test', 'OWNER'],
            'accountant' => ['Kế toán UAT', 'accountant.uat@example.test', 'ACCOUNTANT'],
            'seller_a' => ['Seller A UAT', 'seller-a.uat@example.test', 'SELLER'],
            'seller_b' => ['Seller B UAT', 'seller-b.uat@example.test', 'SELLER'],
            'delivery' => ['Giao hàng UAT', 'delivery.uat@example.test', 'DELIVERY'],
        ])->map(function (array $data): User {
            $user = User::firstOrNew(['email' => $data[1]]);
            $user->fill([
                'name' => $data[0],
                'role_id' => Role::query()->where('key', $data[2])->valueOrFail('id'),
                'is_active' => true,
            ]);
            if (! $user->exists) {
                $user->password = Str::random(64);
            }
            $user->save();

            return $user;
        });

        $lot = Lot::updateOrCreate(
            ['internal_code' => 'UAT-LOT-20260901'],
            ['display_name' => 'Lô UAT 01/09/2026', 'arrived_on' => '2026-09-01', 'notes' => 'Dữ liệu giả phục vụ UAT CRM V1.'],
        );

        $fixtures = [
            ['UAT-WC-008', 'Đồng hồ Odo 8 côn 8 búa', 'WALL_CLOCK', 'Đồng Bạch', 8, 8, 'AVAILABLE', 'CHUA_SPA', 'CHUA_BAO_DUONG', ['odo', 'dong bach'], ['8 con', '8 côn']],
            ['UAT-WC-002', 'Đồng hồ treo tường Junghans', 'WALL_CLOCK', 'Junghans', 2, 2, 'AVAILABLE', 'DA_SPA', 'CHUA_BAO_DUONG', ['junghans'], ['đồng hồ đức']],
            ['UAT-WC-003', 'Đồng hồ treo tường Vedette', 'WALL_CLOCK', 'Vedette', 4, 4, 'RESERVED', 'CHUA_SPA', 'DA_BAO_DUONG', ['vedette'], ['dong ho phap']],
            ['UAT-WC-004', 'Đồng hồ treo tường Kienzle', 'WALL_CLOCK', 'Kienzle', 3, 3, 'CONFIRMED', 'DA_SPA', 'DA_BAO_DUONG', ['kienzle'], []],
            ['UAT-WC-005', 'Đồng hồ treo tường Hermle', 'WALL_CLOCK', 'Hermle', 8, 8, 'SOLD', 'DA_SPA', 'DA_BAO_DUONG', ['hermle'], ['tam búa']],
            ['UAT-BC-001', 'Đồng hồ vai bò cổ điển', 'BULLHORN_CLOCK', 'Japy Frères', 2, 2, 'AVAILABLE', 'CHUA_SPA', 'CHUA_BAO_DUONG', ['vai bò', 'japy'], ['vai bo']],
            ['UAT-BC-002', 'Đồng hồ vai bò men xanh', 'BULLHORN_CLOCK', 'Marti', 2, 2, 'RETURNED', 'DA_SPA', 'CHUA_BAO_DUONG', ['men xanh'], ['hang tra ve']],
            ['UAT-BC-003', 'Đồng hồ vai bò gỗ óc chó', 'BULLHORN_CLOCK', 'Odo', 8, 8, 'AVAILABLE', 'CHUA_SPA', 'DA_BAO_DUONG', ['óc chó'], ['oc cho']],
            ['UAT-BC-004', 'Đồng hồ vai bò mặt số men', 'BULLHORN_CLOCK', 'Đồng Bạch', 4, 4, 'AVAILABLE', 'DA_SPA', 'DA_BAO_DUONG', ['mặt số men'], ['mat so men']],
            ['UAT-BC-005', 'Đồng hồ vai bò Westminster', 'BULLHORN_CLOCK', 'Westminster', 8, 8, 'SOLD', 'DA_SPA', 'DA_BAO_DUONG', ['westminster'], []],
            ['UAT-OT-001', 'Quạt điện cổ Marelli', 'OTHER', 'Marelli', null, null, 'AVAILABLE', 'CHUA_SPA', 'CHUA_BAO_DUONG', ['quạt cổ'], ['quat dien']],
            ['UAT-OT-002', 'Đèn Tiffany hoa văn', 'OTHER', 'Tiffany', null, null, 'AVAILABLE', 'DA_SPA', 'CHUA_BAO_DUONG', ['đèn kính'], ['den tiffany']],
            ['UAT-OT-003', 'Đồng hồ tủ máy Đức', 'OTHER', 'Gustav Becker', 8, 8, 'AVAILABLE', 'CHUA_SPA', 'DA_BAO_DUONG', ['đồng hồ tủ'], ['dong ho tu']],
            ['UAT-OT-004', 'Máy hát đĩa than', 'OTHER', 'Victor', null, null, 'STOPPED', 'CHUA_SPA', 'CHUA_BAO_DUONG', ['máy hát'], ['may hat']],
            ['UAT-OT-005', 'Đèn bàn Art Deco', 'OTHER', 'Art Deco', null, null, 'AVAILABLE', 'DA_SPA', 'DA_BAO_DUONG', ['đèn bàn'], ['den ban']],
        ];

        $products = collect($fixtures)->mapWithKeys(function (array $fixture) use ($lot, $users): array {
            $product = Product::updateOrCreate(['code' => $fixture[0]], [
                'lot_id' => $lot->id,
                'seller_id' => in_array($fixture[6], ['SOLD', 'CONFIRMED'], true) ? $users['seller_a']->id : null,
                'name' => $fixture[1],
                'group' => $fixture[2],
                'type' => 'UAT',
                'brand' => $fixture[3],
                'rod_count' => $fixture[4],
                'hammer_count' => $fixture[5],
                'status' => $fixture[6],
                'body_status' => $fixture[7],
                'movement_status' => $fixture[8],
                'keywords' => $fixture[9],
                'aliases' => $fixture[10],
                'description' => 'Sản phẩm giả dùng để kiểm tra tìm kiếm có dấu và không dấu.',
                'collection_price' => 1000000 + (strlen($fixture[0]) * 10000),
                'listing_price' => 1500000 + (strlen($fixture[0]) * 10000),
                'is_public' => false,
            ]);

            return [$fixture[0] => $product];
        });

        Reservation::updateOrCreate(['id' => '00000000-0000-4000-8000-00000000a001'], [
            'product_id' => $products['UAT-WC-003']->id,
            'user_id' => $users['seller_a']->id,
            'status' => 'ACTIVE',
            'is_active' => true,
            'reserved_at' => now(),
        ]);

        $customers = collect([
            ['Nguyễn An UAT', '0900000001', '0900000001'],
            ['Trần Bình UAT', '0900000002', '0900000002'],
            ['Lê Chi UAT', '0900000003', '0900000003'],
        ])->map(function (array $data): Customer {
            return Customer::updateOrCreate(['normalized_phone' => $data[2]], ['name' => $data[0], 'phone' => $data[1], 'notes' => 'Khách giả UAT']);
        });

        $addresses = [
            [$customers[0], 'Nhà', '12 Đường UAT', 'Quận 1', 'TP.HCM'],
            [$customers[0], 'Văn phòng', '34 Đường Kiểm Thử', 'Quận 3', 'TP.HCM'],
            [$customers[1], 'Nhà', '56 Đường Mẫu', 'Hải Châu', 'Đà Nẵng'],
            [$customers[2], 'Nhà', '78 Đường Demo', 'Hoàn Kiếm', 'Hà Nội'],
        ];
        foreach ($addresses as [$customer, $label, $line, $district, $province]) {
            CustomerAddress::updateOrCreate(
                ['customer_id' => $customer->id, 'label' => $label],
                ['recipient_name' => $customer->name, 'phone' => $customer->phone, 'address_line' => $line, 'district' => $district, 'province' => $province],
            );
        }

        $orderFixtures = [
            [9001, $users['seller_a'], $customers[0], ['UAT-WC-005'], 'SOLD', 'DELIVERED', false],
            [9002, $users['seller_a'], $customers[1], ['UAT-BC-005'], 'IN_FUND', 'DELIVERED', true],
            [9003, $users['seller_b'], $customers[2], ['UAT-WC-002'], 'SOLD', 'DELIVERED', false],
            [9004, $users['seller_b'], $customers[0], ['UAT-BC-003', 'UAT-OT-003'], 'CONFIRMED', 'WAITING_PACK', false],
        ];
        foreach ($orderFixtures as [$id, $seller, $customer, $codes, $status, $deliveryStatus, $funded]) {
            $address = $customer->addresses()->orderBy('id')->firstOrFail();
            $order = Order::updateOrCreate(['id' => $id], [
                'customer_id' => $customer->id,
                'seller_id' => $seller->id,
                'status' => $status,
                'customer_name_snapshot' => $customer->name,
                'customer_phone_snapshot' => $customer->phone,
                'customer_address_snapshot' => ['address_line' => $address->address_line, 'district' => $address->district, 'province' => $address->province],
                'confirmed_at' => now(),
                'sold_at' => $deliveryStatus === 'DELIVERED' ? now() : null,
            ]);
            foreach ($codes as $code) {
                $product = $products[$code];
                $product->update([
                    'status' => in_array($status, ['SOLD', 'IN_FUND'], true) ? 'SOLD' : 'CONFIRMED',
                    'seller_id' => $seller->id,
                ]);
                OrderItem::updateOrCreate(['order_id' => $order->id, 'product_id' => $product->id], [
                    'product_code_snapshot' => $product->code,
                    'product_name_snapshot' => $product->name,
                    'collection_price_snapshot' => $product->collection_price,
                    'sale_price' => ((int) $product->collection_price) + 500000,
                ]);
            }
            Delivery::updateOrCreate(['order_id' => $order->id], [
                'assigned_to_id' => $users['delivery']->id,
                'method' => 'INTERNAL',
                'status' => $deliveryStatus,
                'cod_amount' => $order->items()->sum('sale_price'),
                'delivered_at' => $deliveryStatus === 'DELIVERED' ? now() : null,
            ]);
            if ($funded) {
                FundEntry::updateOrCreate(['order_id' => $order->id], [
                    'received_by_id' => $users['accountant']->id,
                    'amount' => $order->items()->sum('collection_price_snapshot'),
                    'status' => 'IN_FUND',
                    'entered_at' => now(),
                ]);
            }
        }
    }
}
