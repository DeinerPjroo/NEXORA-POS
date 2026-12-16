<?php

namespace App\Domains\Cloud;

use App\Domains\Catalog\SanitizeProductImage;
use App\Models\SupportAttachment;
use App\Models\SupportEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class SupportAttachments
{
    public function prepare(UploadedFile $file): array
    {
        $info = @getimagesize($file->getRealPath());
        $mime = $file->getMimeType();
        abort_unless($file->isValid() && $file->getSize() <= 5 * 1024 * 1024 && in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) && $info && $info[0] * $info[1] <= 12000000 && ($info['mime'] ?? null) === $mime, 422, 'Adjunta una imagen JPG, PNG o WebP de hasta 5 MiB y 12 megapixeles.');
        $image = app(SanitizeProductImage::class)->encode($file, 2000);
        abort_if(strlen($image['bytes']) > 5 * 1024 * 1024, 422, 'La imagen preparada excede 5 MiB.');

        return $image;
    }

    public function store(SupportEvent $event, array $image): SupportAttachment
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Adjuntar requiere la transaccion del ticket.');
        }
        abort_if(SupportAttachment::where('tenant_id', $event->tenant_id)->where('ticket_id', $event->ticket_id)->count() >= 20, 422, 'Este ticket alcanzo 20 imagenes.');
        $bytes = strlen($image['bytes']);
        abort_if((int) SupportAttachment::where('tenant_id', $event->tenant_id)->sum('byte_size') + $bytes > 100 * 1024 * 1024, 422, 'La empresa alcanzo el limite de 100 MiB de imagenes de soporte.');
        $path = $event->tenant_id.'/'.$event->ticket_id.'/'.Str::uuid().'.'.$image['extension'];
        $disk = Storage::disk('support');
        DB::afterRollBack(fn () => $disk->delete($path));
        $disk->put($path, $image['bytes']);

        return SupportAttachment::create(['tenant_id' => $event->tenant_id, 'ticket_id' => $event->ticket_id, 'event_id' => $event->id, 'stored_path' => $path, 'mime' => $image['mime'], 'byte_size' => $bytes, 'sha256' => hash('sha256', $image['bytes']), 'created_at' => now()]);
    }

    public function bytes(SupportAttachment $attachment): string
    {
        $disk = Storage::disk('support');
        abort_unless($disk->exists($attachment->stored_path), 409, 'El adjunto no esta disponible.');
        $bytes = $disk->get($attachment->stored_path);
        abort_unless(strlen($bytes) === $attachment->byte_size && hash_equals($attachment->sha256, hash('sha256', $bytes)), 409, 'No se pudo verificar la integridad del adjunto.');

        return $bytes;
    }
}
