<?php

namespace App\Services;

use App\Enums\PermissionKey;
use App\Enums\ProductStatus;
use App\Models\ApprovedDevice;
use App\Models\Delivery;
use App\Models\MaintenanceEvent;
use App\Models\Order;
use App\Models\OwnerHandover;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\ReturnEvent;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class NotificationRouter
{
    public function __construct(private readonly NotificationService $notifications) {}

    /** @param array{recipients: array<int, User>, exclude?: array<int, User>, title: string, body: string, target_type: string, target_id: string, data?: array<string, mixed>} $message */
    public function send(string $type, array $message): void
    {
        $excluded = collect($message['exclude'] ?? [])->map(fn (User $user): int => $user->id)->all();
        foreach ($message['recipients'] as $recipient) {
            if ($recipient->id === auth()->id() || in_array($recipient->id, $excluded, true)) {
                continue;
            }
            $this->notifications->create($recipient, $type, $message['title'], $message['body'], $message['target_type'], $message['target_id'], $message['data'] ?? []);
        }
    }

    private function team(): Collection
    {
        return $this->usersWith(PermissionKey::NotificationsView);
    }

    public function availableUpdate(Product $product, User $actor): void
    {
        if ($product->status === ProductStatus::Available) {
            $this->notifyOtherMembers($this->team(),collect(),$product,$actor,'product.updated');
        }
    }

    private function notifyOtherMembers(Collection $team, Collection $detailed, Product $product, User $actor, string $type): void
    {
        $title = "{$actor->name} vừa cập nhật sản phẩm";
        $body = "Mã {$product->code} · {$product->name}";
        $this->send($type, ['recipients'=>$team->whereNotIn('id',$detailed->pluck('id')), 'exclude'=>[$actor],
            'title'=>$title,'body'=>$body,'target_type'=>'product','target_id'=>(string)$product->id,
            'data'=>['push'=>compact('title','body')]]);
    }

    public function reservationCreated(Reservation $reservation, int $days, ?User $updater = null): void
    {
        $actorName = $reservation->user?->name ?? 'Thành viên';
        $title = "{$actorName} vừa tạm chốt";
        $body = "{$reservation->product->name} · mã {$reservation->product->code} · trong {$days} ngày";
        $this->send('reservation.created', [
            'exclude' => [$updater ?? $reservation->user],
            'recipients' => $this->team(),
            'title' => $title,
            'body' => $body,
            'target_type' => 'product',
            'target_id' => (string) $reservation->product_id,
            'data' => ['push' => ['title' => $title, 'body' => $body]],
        ]);
    }

    public function reservationReleased(Reservation $reservation, User $actor): void
    {
        $title = "{$actor->name} vừa nhả tạm chốt";
        $body = "{$reservation->product->code} · {$reservation->product->name} · Trở lại trạng thái đang bán";
        $this->send('reservation.released', [
            'exclude' => [$actor],
            'recipients' => $this->team(),
            'title' => $title,
            'body' => $body,
            'target_type' => 'product',
            'target_id' => (string) $reservation->product_id,
            'data' => ['push' => ['title' => $title, 'body' => $body]],
        ]);
    }

    public function reservationExpired(Reservation $hold): void
    {
        $title = "Hết hạn tạm chốt của {$hold->user->name}";
        $body = "{$hold->product->name} · mã {$hold->product->code} · Đã trở lại kho.";
        $this->send('reservation.expired', [
            'recipients' => $this->team(),
            'title'=>$title,'body'=>$body,'target_type'=>'product','target_id'=>(string)$hold->product_id,
            'data'=>['push'=>compact('title','body')],
        ]);
    }

    private function orderRecipients(Order $order, array $additional = []): Collection
    {
        $related = array_filter([$order->seller_id, $order->delivery()->value('assigned_to_id'), ...$additional]);
        return ProductParticipants::members($order->items->pluck('product_id')->all(),$related)->filter(fn(User $u) => $u->hasPermission('notifications.view')
            && ($u->isOwner() || CashJournal::manager($u) || in_array($u->id,$related)));
    }

    public function orderActivity(Order $order, User $actor, string $action, string $message, array $additional = []): void
    {
        $items = $order->items;
        $products = $items->take(2)->map(fn($item) => $item->product_name_snapshot.' · mã '.$item->product_code_snapshot)->implode(', ');
        if ($items->count()>2) $products .= ' và '.($items->count()-2).' sản phẩm khác';
        $title = "{$actor->name} · Đơn #{$order->id}";
        $body = $message.' '.$products;
        $this->send('settlement.'.$action, [
            'recipients'=>$this->orderRecipients($order,$additional), 'exclude'=>[$actor],
            'title'=>$title, 'body'=>$body, 'target_type'=>'order', 'target_id'=>(string)$order->id,
            'data'=>['push'=>['title'=>$title,'body'=>Str::limit((['assign'=>'Phân công giao','deliver'=>'Đã giao khách','receive'=>'Nhận tiền','report'=>'Báo nộp tiền','return'=>'Nhận hàng hoàn','note'=>'Ghi chú chuyến','credit'=>'Đối soát hàng hoàn','refund'=>'Hoàn tiền','cancel'=>'Hủy trước giao'][$action] ?? 'Cập nhật đơn').' · '.$products,180)]],
        ]);
    }

    public function cashActivity(User $actor, string $kind): void
    {
        $label = ['OPENING'=>'ghi số dư đầu kỳ','INCOME'=>'ghi phiếu thu','EXPENSE'=>'ghi phiếu chi',
            'TRANSFER'=>'chuyển quỹ','REVERSAL'=>'điều chỉnh phiếu quỹ'][$kind];
        $title = "{$actor->name} đã {$label}";
        $body = 'Mở sổ quỹ để xem chứng từ.';
        $this->send('cash.'.strtolower($kind), ['recipients'=>$this->activeMembers()->filter(fn(User $u)=>CashJournal::manager($u)),
            'exclude'=>[$actor],'title'=>$title,'body'=>$body,'target_type'=>'cash','target_id'=>'1','data'=>['push'=>compact('title','body')]]);
    }

    public function orderConfirmed(Order $order, ?User $actor = null): void
    {
        $actor ??= $order->seller;
        $actorName = $order->seller->name;
        $items = $order->items->map(fn ($item): string => trim(($item->product_code_snapshot ? $item->product_code_snapshot.' · ' : '').($item->product_name_snapshot ?? '')))->filter();
        $productSummary = $items->take(3)->implode(', ');
        if ($items->count() > 3) {
            $productSummary .= ' và '.($items->count() - 3).' sản phẩm khác';
        }
        $title = $items->count() === 1 ? "{$actorName} vừa chốt sản phẩm" : "{$actorName} vừa chốt đơn";
        $body = $items->count() === 1 ? ($productSummary ?: "Đơn #{$order->id}") : "{$items->count()} sản phẩm: ".($productSummary ?: "Đơn #{$order->id}");
        if ($actor->id !== $order->seller_id) $body .= " ({$actor->name} cập nhật)";
        $this->send('order.confirmed', [
            'exclude' => [$actor],
            'recipients' => $this->team(),
            'title' => $title,
            'body' => $body,
            'target_type' => 'order',
            'target_id' => (string) $order->id,
            'data' => ['push' => ['title' => $title, 'body' => $body]],
        ]);
    }

    public function productActivity(Product $product, User $actor, string $comment): void
    {
        $team = $product->status === ProductStatus::Available ? $this->team() : null;
        $recipients = ($team ?? ProductParticipants::members([$product->id]))->filter(function (User $member) use ($product) {
            $visible = $member->hasPermission('inventory.view') && ($member->overseesInventory()
                || in_array($product->status, [ProductStatus::Available, ProductStatus::Reserved], true)
                || (in_array($product->status, [ProductStatus::Sold, ProductStatus::Confirmed], true) && $product->seller_id === $member->id));

            return $visible;
        });
        if ($team !== null) $this->notifyOtherMembers($team,$recipients,$product,$actor,'product.commented');
        $title = $actor->name.' vừa ghi chú';
        $body = "{$product->name} · mã {$product->code}";
        $body .= ' · '.Str::limit($comment, 180);
        $this->send('product.commented', [
            'recipients' => $recipients, 'exclude' => [$actor], 'title' => $title, 'body' => $body,
            'target_type' => 'product', 'target_id' => (string) $product->id,
            'data' => [ 'push' => ['title' => $title, 'body' => "{$product->name} · mã {$product->code}"]],
        ]);
    }

    public function listingPriceDecreased(Product $product, User $actor, string $field = 'listing_price'): void
    {
        $recipients = $this->team()->filter(fn (User $member): bool => app(ProductPricingPolicy::class)->canViewListing($member)
            && (in_array($product->status, [ProductStatus::Available, ProductStatus::Reserved], true)
                || (in_array($product->status, [ProductStatus::Sold, ProductStatus::Confirmed], true) && $product->seller_id === $member->id)));
        $title = $field==='collection_price' ? 'Giảm giá thu sản phẩm' : 'Giảm giá đăng sản phẩm';
        $body = "{$product->name} · mã {$product->code} · ".number_format($product->getAttribute($field), 0, ',', '.').' ₫';
        $this->send('product.price_updated', [
            'recipients' => $recipients, 'exclude' => [$actor], 'title' => $title, 'body' => $body,
            'target_type' => 'product', 'target_id' => (string) $product->id,
            'data' => ['push' => compact('title', 'body')],
        ]);
    }

    public function deliveryUpdated(Delivery $delivery, User $actor): void
    {
        $recipients = $this->orderRecipients($delivery->order);
        foreach ($delivery->order->items as $item) {
            $item->product->comments()->create(['user_id'=>$actor->id,'body'=>"Đơn #{$delivery->order_id} · Trạng thái vận chuyển: {$delivery->status->value}."]);
        }
        $this->send('delivery.updated', [
            'recipients' => $recipients,
            'exclude' => [$actor],
            'title' => 'Trạng thái giao hàng đã cập nhật',
            'body' => "Đơn #{$delivery->order_id}: {$delivery->status->value}.",
            'target_type' => 'delivery',
            'target_id' => (string) $delivery->id,
        ]);
    }

    public function orderFunded(Order $order, User $actor): void
    {
        foreach ($order->items as $item) {
            $item->product->comments()->create(['user_id'=>$actor->id,'body'=>"Đã nhập quỹ đơn #{$order->id}."]);
        }
        $this->send('fund.received', [
            'recipients' => $this->orderRecipients($order),
            'exclude' => [$actor],
            'title' => 'Đơn hàng đã nhập quỹ',
            'body' => "Đơn #{$order->id} đã được ghi nhận tiền thu.",
            'target_type' => 'order',
            'target_id' => (string) $order->id,
        ]);
    }

    public function handoverCreated(OwnerHandover $handover, User $actor): void
    {
        $title = "{$actor->name} gửi phiếu bàn giao tiền";
        $amount = number_format($handover->total_amount, 0, ',', '.');
        $body = "Phiếu #{$handover->id} · {$amount} ₫ · Chờ Người làm thuê xác nhận đã nhận tiền.";
        foreach ($this->usersWith(PermissionKey::FinanceApprove) as $owner) {
            if ($owner->isOwner()) {
                $this->notifications->create($owner, 'handover.created', $title, $body, 'owner_handover',
                    (string)$handover->id, ['push'=>['title'=>$title, 'body'=>'Mở sổ quỹ để xác nhận phiếu #'.$handover->id.'.']]);
            }
        }
    }

    public function handoverReceived(OwnerHandover $handover): void
    {
        $this->send('handover.received', [
            'recipients' => [$handover->createdBy],
            'exclude' => [$handover->receivedBy],
            'title' => 'Người làm thuê đã nhận bàn giao',
            'body' => "Phiếu bàn giao #{$handover->id} đã được nhận.",
            'target_type' => 'owner_handover',
            'target_id' => (string) $handover->id,
        ]);
    }

    public function returnCreated(ReturnEvent $returnEvent): void
    {
        $returnEvent->loadMissing('order.seller');
        $this->send('return.created', [
            'recipients' => ProductParticipants::members([$returnEvent->product_id])->filter(fn(User $u)=>$u->overseesInventory() || $u->id === $returnEvent->order?->seller_id),
            'title' => 'Có hàng trả lại',
            'body' => "Sản phẩm #{$returnEvent->product_id} đã được ghi nhận trả hàng.",
            'target_type' => 'product',
            'target_id' => (string) $returnEvent->product_id,
        ]);
    }

    public function maintenanceCompleted(MaintenanceEvent $event, User $actor): void
    {
        $summary = $event->type === 'BODY_SPA' ? 'Đã Spa' : 'Đã bảo dưỡng';
        if ($event->assignee) $summary .= ' · '.$event->assignee->name;
        $this->maintenanceHistory($event->product,$actor,$summary,[$event->assignee_id]);
    }

    public function maintenanceHistory(Product $product, User $actor, string $summary, array $people): void
    {
        $product->comments()->create(['user_id'=>$actor->id,'body'=>$summary]);
        $title = "{$actor->name} cập nhật {$product->name} · mã {$product->code}";
        $team = $product->status === ProductStatus::Available ? $this->team() : null;
        $recipients = ($team ?? ProductParticipants::members([$product->id],$people))->filter(fn(User $u)=>$u->overseesInventory() || in_array($u->id,$people,true) || ($u->hasPermission('inventory.view') && in_array($product->status,[ProductStatus::Available,ProductStatus::Reserved],true)));
        if ($team !== null) $this->notifyOtherMembers($team,$recipients,$product,$actor,'maintenance.completed');
        $this->send('maintenance.completed', [
            'recipients'=>$recipients,
            'exclude'=>[$actor],'title'=>$title,'body'=>$summary,'target_type'=>'product','target_id'=>(string)$product->id,
            'data'=>['push'=>['title'=>$title,'body'=>'Mở sản phẩm để xem cập nhật.']],
        ]);
    }

    public function deviceApproved(ApprovedDevice $device): void
    {
        $this->send('device.approved', [
            'recipients' => [$device->user],
            'title' => 'Thiết bị đã được duyệt',
            'body' => "Thiết bị {$device->name} đã được Người làm thuê duyệt.",
            'target_type' => 'approved_device',
            'target_id' => (string) $device->id,
        ]);
    }

    public function deviceRevoked(ApprovedDevice $device): void
    {
        $this->send('device.revoked', [
            'recipients' => [$device->user],
            'title' => 'Thiết bị đã bị thu hồi',
            'body' => "Thiết bị {$device->name} không còn được phép truy cập.",
            'target_type' => 'approved_device',
            'target_id' => (string) $device->id,
        ]);
    }

    /** @return Collection<int, User> */
    private function usersWith(PermissionKey $permission): Collection
    {
        return User::query()->where('is_active', true)->whereHas('role.permissions', fn ($query) => $query->where('key', $permission->value))->get();
    }

    /** @return Collection<int, User> */
    private function activeMembers(): Collection
    {
        return User::query()->where('is_active', true)->whereNotNull('role_id')->get();
    }
}
