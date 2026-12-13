<?php

namespace App\Domains\Sales;

use App\Models\PaymentCapture;
use App\Models\PaymentCaptureDevice;
use Illuminate\Database\Eloquent\Model;

final class CaptureDeviceRealtime
{
    public static function configuration(PaymentCaptureDevice $device): array
    {
        $config = config('broadcasting.connections.reverb');
        if (config('broadcasting.default') !== 'reverb' || empty($config['key']) || empty($config['secret']) || empty($config['app_id']) || empty($config['options']['host'])) {
            return ['enabled' => false];
        }

        return ['enabled' => true, 'key' => $config['key'], 'host' => $config['options']['host'], 'port' => (int) $config['options']['port'], 'scheme' => $config['options']['scheme'], 'channel' => 'capture-device.'.$device->public_id];
    }

    public static function changed(Model $model): void
    {
        if (config('broadcasting.default') !== 'reverb') {
            return;
        }
        $device = $model instanceof PaymentCaptureDevice ? $model : ($model instanceof PaymentCapture && $model->capture_device_id ? PaymentCaptureDevice::find($model->capture_device_id) : null);
        if (! $device) {
            return;
        }
        $publicId = $device->public_id;
        PaymentsRealtime::defer('capture-device.'.$publicId, fn () => new CaptureDeviceChanged($publicId));
    }
}
