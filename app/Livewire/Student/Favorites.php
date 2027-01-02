<?php

namespace App\Livewire\Student;

use App\Models\CourseFavorite;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Meus favoritos (wishlist) — só os do próprio aluno (Onda 1 pós-roadmap). */
#[Layout('layouts.student', ['bandHeight' => 240, 'active' => 'favorites', 'title' => 'Alvora — Meus Favoritos'])]
class Favorites extends Component
{
    public ?string $feedback = null;

    public function remove(int $favoriteId): void
    {
        // Escopo pelo dono: favorito de outro aluno simplesmente não existe aqui.
        CourseFavorite::where('user_id', Auth::id())->whereKey($favoriteId)->delete();
        $this->feedback = 'Curso removido dos seus favoritos.';
    }

    public function render()
    {
        $favorites = CourseFavorite::where('user_id', Auth::id())
            ->with([
                'course' => fn ($q) => $q->withoutGlobalScopes()
                    ->with(['instructor:id,name', 'category:id,name'])
                    ->withCount(['lessons', 'visibleReviews'])
                    ->withAvg('visibleReviews', 'rating'),
            ])
            ->latest('id')
            ->get();

        return view('livewire.student.favorites', ['favorites' => $favorites]);
    }
}
