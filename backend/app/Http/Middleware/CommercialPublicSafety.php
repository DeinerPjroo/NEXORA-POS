<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class CommercialPublicSafety
{
    public function handle(Request $request, Closure $next)
    {
        try {
            $response = $next($request);
            // Laravel's routing pipeline can render an exception before returning here.
            if ($response->getStatusCode() >= 500) {
                return response()->json(['message' => 'El servicio comercial no esta disponible temporalmente.'], 503)->header('Cache-Control', 'no-store');
            }

            return $response->header('X-Content-Type-Options', 'nosniff');
        } catch (ValidationException $error) {
            return response()->json(['message' => 'Revisa los campos de la solicitud.', 'errors' => $error->errors()], 422)->header('Cache-Control', 'no-store');
        } catch (HttpExceptionInterface $error) {
            return response()->json(['message' => $error->getStatusCode() < 500 ? $error->getMessage() : 'El servicio comercial no esta disponible temporalmente.'], $error->getStatusCode(), $error->getHeaders())->header('Cache-Control', 'no-store');
        } catch (\Throwable $error) {
            Log::error('Commercial public service unavailable.', ['type' => class_basename($error)]);

            return response()->json(['message' => 'El servicio comercial no esta disponible temporalmente.'], 503)->header('Cache-Control', 'no-store');
        }
    }
}
