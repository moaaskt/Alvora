<?php

namespace App\Livewire\Instructor;

use App\Livewire\Concerns\ManagesCoupons;
use App\Models\Coupon;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Cupons do instrutor independente (Onda 1 pós-roadmap): só valem nos
 * cursos dele e ele só enxerga/alterna os próprios.
 */
class Coupons extends Component
{
    use ManagesCoupons;

    public function mount(): void
    {
        abort_unless(Auth::user()?->isApprovedIndependentInstructor(), 403);
    }

    protected function couponOwnerId(): ?int
    {
        return Auth::id();
    }

    protected function couponQuery()
    {
        return Coupon::where('instructor_id', Auth::id());
    }

    public function render()
    {
        return view('livewire.instructor.coupons', [
            'coupons' => $this->couponQuery()->latest('id')->get(),
        ])->layout('layouts.instructor', [
            'title' => 'Meus Cupons — ALVORA',
            'breadcrumb' => 'Cupons de desconto',
        ]);
    }
}
