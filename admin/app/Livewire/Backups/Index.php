<?php

namespace App\Livewire\Backups;

use App\Jobs\CreateDatabaseBackupJob;
use App\Livewire\Concerns\AuthorizesAdminActions;
use App\Models\DatabaseBackup;
use App\Services\DatabaseBackupService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::app')]
#[Title('GoGate')]
class Index extends Component
{
    use AuthorizesAdminActions, WithPagination;

    public bool $includeRequestLogs = true;

    public bool $includeAuditLogs = true;

    public ?int $confirmingDeleteId = null;

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        $this->authorizeAnyPermission('backups.create', 'backups.download', 'backups.delete');
    }

    public function createBackup(): void
    {
        $this->authorizePermission('backups.create');
        $this->resetMessages();

        $suffix = match (true) {
            $this->includeRequestLogs && $this->includeAuditLogs => 'full',
            ! $this->includeRequestLogs && ! $this->includeAuditLogs => 'core',
            ! $this->includeRequestLogs => 'no-reqlogs',
            default => 'no-auditlogs',
        };
        $filename = sprintf('gogate-backup-%s-%s.sql', $suffix, now()->format('Ymd-His'));

        $backup = DatabaseBackup::query()->create([
            'user_id' => Auth::id(),
            'filename' => $filename,
            'disk' => 'local',
            'path' => 'backups/'.$filename,
            'include_request_logs' => $this->includeRequestLogs,
            'include_audit_logs' => $this->includeAuditLogs,
            'status' => 'queued',
        ]);

        CreateDatabaseBackupJob::dispatch($backup->id);

        $this->audit('backup.requested', 'database_backup', $backup->id, [
            'filename' => $filename,
            'include_request_logs' => $this->includeRequestLogs,
            'include_audit_logs' => $this->includeAuditLogs,
        ]);

        $this->feedbackMessage = __('backups.queued', ['name' => $filename]);
    }

    public function confirmDelete(int $id): void
    {
        $this->authorizePermission('backups.delete');
        $this->confirmingDeleteId = $id;
    }

    public function deleteBackup(int $id, DatabaseBackupService $service): void
    {
        $this->authorizePermission('backups.delete');
        $this->resetMessages();

        $backup = DatabaseBackup::query()->findOrFail($id);
        $filename = $backup->filename;
        $service->delete($backup);

        $this->audit('backup.deleted', 'database_backup', $id, ['filename' => $filename]);
        $this->confirmingDeleteId = null;
        $this->feedbackMessage = __('backups.deleted', ['name' => $filename]);
    }

    public function render(): View
    {
        $this->authorizeAnyPermission('backups.create', 'backups.download', 'backups.delete');

        return view('livewire.backups.index', [
            'backups' => DatabaseBackup::query()
                ->with('user:id,name,email')
                ->latest('id')
                ->paginate(15),
        ]);
    }

    private function resetMessages(): void
    {
        $this->feedbackMessage = null;
        $this->errorMessage = null;
    }
}
