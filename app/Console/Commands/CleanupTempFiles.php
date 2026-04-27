<?php

namespace App\Console\Commands;

use App\Models\UploadedFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupTempFiles extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'pdf:cleanup {--force : Force cleanup without confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clean up expired temporary PDF files';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Starting PDF temporary file cleanup...');
        
        // Find expired files
        $expiredFiles = UploadedFile::where('expires_at', '<', now())->get();
        
        $count = $expiredFiles->count();
        
        if ($count === 0) {
            $this->info('No expired files to clean up.');
            return Command::SUCCESS;
        }
        
        $this->info("Found {$count} expired file(s).");
        
        if (!$this->option('force') && !$this->confirm('Do you want to delete these files?')) {
            $this->info('Cleanup cancelled.');
            return Command::SUCCESS;
        }
        
        $deleted = 0;
        $errors = 0;
        
        foreach ($expiredFiles as $file) {
            try {
                if (Storage::disk('public')->exists($file->path)) {
                    Storage::disk('public')->delete($file->path);
                }

                $file->delete();

                $deleted++;
                $this->line("Deleted: {$file->original_name}");
            } catch (\Exception $e) {
                $errors++;
                $this->error("Failed to delete {$file->original_name}: {$e->getMessage()}");
            }
        }
        
        $this->info("Cleanup complete. Deleted: {$deleted}, Errors: {$errors}");
        
        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
