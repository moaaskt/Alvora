<?php

namespace App\Livewire\Instructor;

use App\Models\CourseOrder;
use App\Models\InstructorPayoutProfile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** Extrato de vendas do instrutor independente + dados de repasse (Pix). */
class Sales extends Component
{
    public string $pix_key_type = 'email';
    public string $pix_key = '';
    public string $holder_name = '';
    public ?string $feedback = null;

    public function mount(): void
    {
        abort_unless(Auth::user()?->isApprovedIndependentInstructor(), 403);

        $payout = $this->payoutProfile();
        if ($payout) {
            $this->pix_key_type = $payout->pix_key_type;
            $this->holder_name = $payout->holder_name;
        } else {
            $this->holder_name = Auth::user()->name;
        }
    }

    protected function payoutProfile(): ?InstructorPayoutProfile
    {
        return InstructorPayoutProfile::where('user_id', Auth::id())->first();
    }

    public function savePayout(): void
    {
        $this->validate([
            'pix_key_type' => ['required', Rule::in(array_keys(InstructorPayoutProfile::PIX_TYPES))],
            'pix_key' => 'required|string|min:3|max:255',
            'holder_name' => 'required|string|min:3|max:255',
        ], [
            'pix_key.required' => 'Informe a chave Pix que vai receber seus repasses.',
            'holder_name.required' => 'Informe o nome do titular da conta.',
        ]);

        $profile = Auth::user()->instructorProfile;
        $key = trim($this->pix_key);

        InstructorPayoutProfile::updateOrCreate(
            ['user_id' => Auth::id()],
            [
                'instructor_profile_id' => $profile->id,
                'pix_key_type' => $this->pix_key_type,
                'pix_key' => $key,
                'pix_key_masked' => InstructorPayoutProfile::maskPixKey($this->pix_key_type, $key),
                'holder_name' => trim($this->holder_name),
                'status' => 'active',
            ],
        );

        $this->pix_key = '';
        $this->feedback = 'Dados de repasse salvos. Seus cursos pagos já podem ser vendidos.';
    }

    public function render()
    {
        $orders = CourseOrder::where('instructor_id', Auth::id())
            ->with(['course:id,title,slug', 'buyer:id,name,email'])
            ->latest('id')
            ->get();

        $paid = $orders->where('status', CourseOrder::STATUS_PAID);

        return view('livewire.instructor.sales', [
            'orders' => $orders,
            'payout' => $this->payoutProfile(),
            'grossCents' => (int) $paid->sum('amount_cents'),
            'commissionCents' => (int) $paid->sum('commission_cents'),
            'netCents' => (int) $paid->sum('instructor_net_cents'),
            'pendingPayoutCents' => (int) $paid->where('payout_status', CourseOrder::PAYOUT_PENDING)->sum('instructor_net_cents'),
            'paidPayoutCents' => (int) $paid->where('payout_status', CourseOrder::PAYOUT_PAID)->sum('instructor_net_cents'),
            'salesCount' => $paid->count(),
        ])->layout('layouts.instructor', [
            'title' => 'Minhas Vendas — ALVORA',
            'breadcrumb' => 'Vendas e repasses',
        ]);
    }
}
