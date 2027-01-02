<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\ManagesCoupons;
use App\Models\Coupon;
use Livewire\Component;

/**
 * Cupons da plataforma (Onda 1 pós-roadmap): valem em qualquer curso
 * independente. O admin enxerga também os dos instrutores, mas só
 * cria/alterna os da plataforma.
 */
class CouponManager extends Component
{
    use ManagesCoupons;

    protected function couponOwnerId(): ?int
    {
        return null;
    }

    protected function couponQuery()
    {
        return Coupon::whereNull('instructor_id');
    }

    public function render()
    {
        return view('livewire.admin.coupon-manager', [
            'coupons' => Coupon::with('instructor:id,name')->latest('id')->get(),
        ])->layout('layouts.admin', [
            'title' => 'Cupons de Desconto — ALVORA',
            'breadcrumb' => 'Cupons',
        ]);
    }
}
