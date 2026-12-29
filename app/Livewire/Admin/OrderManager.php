<?php

namespace App\Livewire\Admin;

use App\Models\CourseOrder;
use Livewire\Component;
use Livewire\WithPagination;

/** Pedidos B2C e baixa manual de repasse ao instrutor. */
class OrderManager extends Component
{
    use WithPagination;

    public string $status = 'all';
    public string $payoutReference = '';
    public ?int $payingOrderId = null;
    public ?string $feedback = null;

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function markPayoutPaid(int $orderId): void
    {
        $this->validate([
            'payoutReference' => 'required|string|min:3|max:255',
        ], [
            'payoutReference.required' => 'Informe a referência do Pix enviado ao instrutor.',
        ]);

        $order = CourseOrder::findOrFail($orderId);

        if ($order->status !== CourseOrder::STATUS_PAID || $order->payout_status !== CourseOrder::PAYOUT_PENDING) {
            $this->feedback = 'Este pedido não tem repasse pendente.';

            return;
        }

        $order->update([
            'payout_status' => CourseOrder::PAYOUT_PAID,
            'payout_paid_at' => now(),
            'payout_reference' => trim($this->payoutReference),
        ]);

        $this->payoutReference = '';
        $this->payingOrderId = null;
        $this->feedback = 'Repasse marcado como pago.';
    }

    public function render()
    {
        $query = CourseOrder::with([
            'course:id,title,slug',
            'buyer:id,name,email',
            'instructor:id,name,email',
            'instructor.instructorProfile.payoutProfile',
        ])->latest('id');

        if ($this->status !== 'all') {
            $query->where('status', $this->status);
        }

        $paid = CourseOrder::where('status', CourseOrder::STATUS_PAID);

        return view('livewire.admin.order-manager', [
            'orders' => $query->paginate(15),
            'grossCents' => (int) (clone $paid)->sum('amount_cents'),
            'commissionCents' => (int) (clone $paid)->sum('commission_cents'),
            'pendingPayoutCents' => (int) (clone $paid)->where('payout_status', CourseOrder::PAYOUT_PENDING)->sum('instructor_net_cents'),
            'ordersCount' => CourseOrder::count(),
        ])->layout('layouts.admin', [
            'title' => 'Pedidos de Cursos — ALVORA',
            'breadcrumb' => 'Pedidos B2C',
        ]);
    }
}
