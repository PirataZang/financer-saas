<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Runs on every backend boot (entrypoint.sh): the files bucket has to exist before the first upload. */
class FilesBucketCommand extends Command
{
    protected $signature = 'files:bucket';

    protected $description = 'Cria o bucket de arquivos (FILES_DISK=s3) se ainda não existir';

    public function handle(): int
    {
        if (config('filesystems.files') !== 's3') {
            $this->line('FILES_DISK não é s3: os arquivos ficam em storage/app/private.');

            return self::SUCCESS;
        }

        $client = Storage::disk('s3')->getClient();
        $bucket = config('filesystems.disks.s3.bucket');

        // The storage container may still be starting.
        foreach (range(1, 15) as $attempt) {
            try {
                if (!$client->doesBucketExistV2($bucket)) {
                    $client->createBucket(['Bucket' => $bucket]);
                }
                $this->info("Bucket {$bucket} pronto.");

                return self::SUCCESS;
            } catch (Throwable $e) {
                $this->warn("Storage indisponível ({$attempt}/15): {$e->getMessage()}");
                sleep(2);
            }
        }

        $this->error("Não foi possível criar o bucket {$bucket}. Uploads vão falhar até o storage responder.");

        return self::FAILURE;
    }
}
