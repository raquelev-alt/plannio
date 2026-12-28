<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Prepara el almacén de archivos: crea el bucket si no existe y comprueba que se puede escribir y leer. No borra nada. */
final class StorageSetup extends Command
{
    protected $signature = 'plannio:storage-setup {--tries=20}';

    protected $description = 'Crea el bucket de archivos si falta y comprueba lectura y escritura';

    public function handle(): int
    {
        $disk = Storage::disk();
        $cfg = $disk->getConfig();
        for ($i = 1, $max = (int) $this->option('tries'); $i <= $max; $i++) {
            try {
                if (($cfg['driver'] ?? '') === 's3' && $disk instanceof \Illuminate\Filesystem\AwsS3V3Adapter) {
                    $s3 = $disk->getClient();
                    if (! $s3->doesBucketExistV2($cfg['bucket'], false)) {
                        $s3->createBucket(['Bucket' => $cfg['bucket']]);
                        $this->info("Bucket «{$cfg['bucket']}» creado.");
                    }
                }
                $probe = 'plannio-comprobacion.txt';
                $disk->put($probe, 'ok');
                if ($disk->get($probe) !== 'ok') {
                    throw new \RuntimeException('lo escrito no coincide con lo leído');
                }
                $disk->delete($probe);
                $this->info('Almacén de archivos listo.');

                return self::SUCCESS;
            } catch (\Throwable $e) {
                $this->warn("Intento $i de $max: ".mb_substr($e->getMessage(), 0, 200));
                sleep(2);
            }
        }
        $this->error('El almacén de archivos no respondió.');

        return self::FAILURE;
    }
}
