<?php

namespace App\Domains\Sales;

use App\Domains\Catalog\CatalogSearch;
use App\Domains\Cloud\CloudEntitlements;
use App\Models\Branch;
use App\Models\PaymentCapture;
use App\Models\PaymentEvidence;
use App\Models\PaymentVerificationRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

final class PaymentOperationsReport
{
    public function read(User $actor, array $data): array
    {
        Gate::authorize('payments.reports.view');
        Gate::authorize('payments.verification.view');
        CloudEntitlements::assertModules($actor->tenant_id, ['analytics']);
        if (! empty($data['branch_id'])) {
            Branch::findOrFail($data['branch_id']);
        }
        $company = $actor->tenant()->firstOrFail();
        $zone = $company->timezone;
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from'], $zone);
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to'], $zone);
        abort_unless($from->diffInDays($to) <= 365, 422, 'El reporte admite hasta 366 dias.');
        $start = $from->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
        $end = $to->addDay()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
        $requests = PaymentVerificationRequest::query();
        $captures = PaymentCapture::query();
        $evidence = PaymentEvidence::where('purpose', 'payment');
        foreach ([$requests, $captures, $evidence] as $query) {
            $query->where('created_at', '>=', $start)->where('created_at', '<', $end);
            if (! empty($data['branch_id'])) {
                $query->where('branch_id', $data['branch_id']);
            }
        }
        if (! empty($data['employee_name'])) {
            Gate::authorize('team.view');
            $users = User::where('tenant_id', $actor->tenant_id)->whereRaw("name LIKE ? ESCAPE '!'", [CatalogSearch::pattern($data['employee_name'])])->select('id');
            $requests->whereIn('created_by', clone $users);
            $captures->whereIn('created_by', clone $users);
            $evidence->whereIn('authorized_by', clone $users);
        }
        if (! empty($data['device_id'])) {
            $captures->where('capture_device_id', $data['device_id']);
            $evidence->whereIn('capture_id', PaymentCapture::where('capture_device_id', $data['device_id'])->select('id'));
        }
        $roots = $requests->orderBy('id')->limit(5001)->get(['id', 'status', 'amount', 'currency', 'created_at', 'resolved_at']);
        $issued = $captures->limit(5001)->get(['id', 'channel']);
        $files = $evidence->limit(5001)->get(['id', 'source', 'capture_id', 'byte_size']);
        abort_if($roots->count() > 5000 || $issued->count() > 5000 || $files->count() > 5000, 422, 'El periodo supera 5000 registros por fuente; reduce fechas o sucursal.');
        $states = ['pending' => 'Pendientes', 'approved' => 'Aprobadas', 'rejected' => 'Rechazadas', 'cancelled' => 'Canceladas'];
        $totals = [];
        $details = [];
        foreach ($roots as $root) {
            abort_unless(isset($states[$root->status]), 409, 'Estado de solicitud no reconocido.');
            $seconds = $root->resolved_at === null ? null : $root->resolved_at->getTimestamp() - $root->created_at->getTimestamp();
            abort_if($seconds !== null && $seconds < 0, 409, 'Revisa las fechas de resolucion de solicitudes.');
            $key = $root->currency.':'.$root->status;
            $totals[$key] ??= ['currency' => $root->currency, 'status' => $states[$root->status], 'count' => 0, 'amount' => '0.0000', 'timed' => 0, 'seconds' => 0];
            $totals[$key]['count']++;
            $totals[$key]['amount'] = bcadd($totals[$key]['amount'], $root->amount, 4);
            if ($seconds !== null) {
                $totals[$key]['timed']++;
                $totals[$key]['seconds'] += $seconds;
            }
            $details[] = [(string) $root->id, $root->currency, $states[$root->status], $root->amount, $root->created_at->copy()->setTimezone($zone)->format('Y-m-d H:i:s P'), $root->resolved_at?->copy()->setTimezone($zone)->format('Y-m-d H:i:s P') ?? 'Sin resolucion registrada', $seconds === null ? 'No disponible' : (string) $seconds];
        }
        $statusRows = array_values(array_map(fn ($row) => [$row['currency'], $row['status'], (string) $row['count'], $row['amount'], (string) $row['timed'], $row['timed'] === 0 ? 'No disponible' : bcdiv((string) $row['seconds'], (string) $row['timed'], 2)], $totals));
        $channels = [];
        foreach ($issued as $capture) {
            $channels[$capture->channel] = ($channels[$capture->channel] ?? 0) + 1;
        }
        $sources = [];
        foreach ($files as $file) {
            $sources[$file->source] ??= ['count' => 0, 'bytes' => 0];
            $sources[$file->source]['count']++;
            $sources[$file->source]['bytes'] += $file->byte_size;
        }
        $devices = PaymentCapture::whereIn('id', $files->where('source', 'device')->pluck('capture_id')->filter())->whereNotNull('capture_device_id')->pluck('capture_device_id')->unique()->count();
        $sourceNames = ['operator' => 'Carga desde caja', 'upload' => 'Carga desde caja', 'qr' => 'QR temporal', 'device' => 'Telefono vinculado'];
        $sections = [
            ['title' => 'Solicitudes creadas en el periodo, estado actual', 'columns' => ['Moneda', 'Estado actual', 'Solicitudes', 'Importe solicitado (no ingreso)', 'Resoluciones con tiempo', 'Promedio segundos observados'], 'rows' => $statusRows],
            ['title' => 'Solicitudes Capture creadas por canal declarado', 'columns' => ['Canal declarado', 'Solicitudes creadas'], 'rows' => collect($channels)->map(fn ($count, $channel) => [$sourceNames[$channel] ?? (string) $channel, (string) $count])->values()->all()],
            ['title' => 'Comprobantes de pago registrados por origen real', 'columns' => ['Origen real', 'Comprobantes registrados', 'Bytes al cargar (no ocupacion actual)'], 'rows' => collect($sources)->map(fn ($row, $source) => [$sourceNames[$source] ?? (string) $source, (string) $row['count'], (string) $row['bytes']])->values()->all()],
            ['title' => 'Dispositivos vinculados con carga registrada', 'columns' => ['Dispositivos logicos distintos'], 'rows' => [[(string) $devices]]],
        ];

        return ['company_name' => $company->name, 'timezone' => $zone, 'from' => $data['from'], 'to' => $data['to'], 'filters' => (object) $data, 'count' => $roots->count(), 'summary' => [], 'columns' => ['Solicitud', 'Moneda', 'Estado actual', 'Importe solicitado', 'Creada', 'Resuelta', 'Segundos observados'], 'payment_rows' => $details, 'sections' => $sections, 'generated_at' => now()->toIso8601String(), 'notes' => 'Solicitudes por fecha de creacion y estado actual: los importes solicitados no son cobros ni ingresos. Tiempos solo entre fechas reales registradas; promedios en segundos con dos decimales, sin imputar cero a los pendientes. Capture creado y comprobantes cargados son cohortes independientes; no deducir fallos ni conversiones. Bytes historicos no equivalen a espacio ocupado actual. Dispositivos logicos no equivalen a telefonos fisicos. Filtro de dispositivo solo aplica a Capture y comprobantes, no a solicitudes de verificacion. No incluye imagenes, tokens, rutas privadas ni confirmacion bancaria.'];
    }
}
