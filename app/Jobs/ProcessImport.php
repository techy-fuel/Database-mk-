<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Support\Import\Importer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Checks a file, or saves its approved rows. If it stops halfway, running it again continues safely. */
class ProcessImport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(private readonly int $batchId) {}

    public function middleware(): array
    {
        return [new HidesQueryValues];
    }

    public function handle(): void
    {
        $batch = ImportBatch::findOrFail($this->batchId);
        $actor = $batch->status === 'importing' ? $batch->approver : $batch->uploader;
        [$locale, $previous] = [App::getLocale(), Auth::user()];
        try {
            App::setLocale($actor->locale);
            Auth::setUser($actor);
            if ($batch->status === 'checking') {
                (new Importer($batch))->check(Storage::path($batch->path));
                $batch->advance(['checking'], 'review');
            } elseif ($batch->status === 'importing') {
                (new Importer($batch))->import($actor);
                $batch->advance(['importing'], 'done', ['finished_at' => now()]);
                AuditLog::record('import.finished', $batch, null, $batch->counts());
            }
        } catch (ValidationException $e) {
            $batch->advance(['checking', 'importing'], 'failed', ['error' => mb_substr($e->getMessage(), 0, 255)]);
        } finally {
            $previous ? Auth::setUser($previous) : Auth::forgetUser();
            App::setLocale($locale);
        }
    }

    public function failed(?Throwable $e): void
    {
        ImportBatch::find($this->batchId)?->advance(['checking', 'importing'], 'failed', ['error' => null]);
    }
}
