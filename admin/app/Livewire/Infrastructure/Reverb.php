<?php

namespace App\Livewire\Infrastructure;

use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Services\ReverbMonitor;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Reverb — Infraestrutura')]
class Reverb extends Component
{
    use AuthorizesAdminActions;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('reverb.view'), 403);
    }

    public function render(ReverbMonitor $monitor): View
    {
        abort_unless(auth()->user()?->can('reverb.view'), 403);

        return view('livewire.infrastructure.reverb', ['metrics' => $monitor->snapshot()]);
    }
}
