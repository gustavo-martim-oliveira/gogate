<?php

namespace App\Livewire\Infrastructure;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Services\PostgresMonitor;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Database — Infraestrutura')]
class Database extends Component
{
    use AuthorizesAdminActions;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('database.view'), 403);
    }

    public function render(PostgresMonitor $monitor): View
    {
        abort_unless(auth()->user()?->can('database.view'), 403);

        return view('livewire.infrastructure.database', ['metrics' => $monitor->snapshot()]);
    }
}
