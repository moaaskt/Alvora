<?php

namespace App\Livewire\Student;

use App\Models\CourseOrder;
use App\Services\CourseOrderService;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.student', ['bandHeight' => 240, 'active' => 'purchases', 'title' => 'Alvora — Minhas Compras'])]
class Purchases extends Component
{
    public ?string $feedback = null;
    public ?string $error = null;

    public function mount(): void
    {
        match (request()->query('status')) {
            'sucesso' => $this->feedback = 'Pagamento recebido pelo Mercado Pago. Assim que ele confirmar, o curso é liberado em Meu Aprendizado.',
            'pendente' => $this->feedback = 'Pagamento pendente de confirmação. O curso é liberado automaticamente quando o Mercado Pago aprovar.',
            default => null,
        };
    }

    public function requestRefund(int $orderId, CourseOrderService $orders): void
    {
        $this->feedback = null;
        $this->error = null;

        $order = CourseOrder::where('buyer_id', Auth::id())->findOrFail($orderId);

        try {
            $orders->requestRefund(Auth::user(), $order);
            $this->feedback = 'Reembolso processado. O acesso ao curso foi encerrado e o valor volta pelo Mercado Pago.';
        } catch (DomainException|\RuntimeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render()
    {
        $orders = CourseOrder::where('buyer_id', Auth::id())
            ->with(['course:id,title,slug,thumbnail', 'instructor:id,name'])
            ->latest('id')
            ->get();

        return view('livewire.student.purchases', ['orders' => $orders]);
    }
}
