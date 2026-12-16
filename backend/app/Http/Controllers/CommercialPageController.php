<?php

namespace App\Http\Controllers;

use App\Domains\Cloud\CommercialWebsite;
use Illuminate\Http\Request;

final class CommercialPageController extends Controller
{
    public const PUBLIC_PATHS = ['/', '/sitio', '/comercial', '/planes', '/explorar', '/demostracion', '/legal/privacidad', '/legal/terminos', '/legal/tratamiento'];

    public function page(Request $request, CommercialWebsite $site)
    {
        $file = base_path('../frontend/dist/index.html');
        abort_unless(is_file($file), 503, 'Compila el sitio antes de habilitar su entrega publica.');
        $public = in_array('/'.$request->path(), self::PUBLIC_PATHS, true) || $request->path() === '/';
        $config = $public ? $site->published() : $site->defaults();

        return response($this->html(file_get_contents($file), $config, '/'.trim($request->path(), '/'), $public))->header('Content-Type', 'text/html; charset=UTF-8')->header('Cache-Control', 'no-store')->header('X-Robots-Tag', $public && $config['seo']['indexable'] && $config['seo']['site_url'] ? 'index, follow' : 'noindex, nofollow');
    }

    public function html(string $template, array $c, string $path, bool $public = true): string
    {
        $e = fn ($text) => htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $index = $public && $c['seo']['indexable'] && $c['seo']['site_url'];
        $legal = ['/legal/privacidad' => ['privacy', 'Politica de privacidad'], '/legal/terminos' => ['terms', 'Terminos y condiciones'], '/legal/tratamiento' => ['data_policy', 'Tratamiento de datos personales']][$path] ?? null;
        $title = $public ? ($legal ? $legal[1].' · NEXORA POS' : $c['seo']['title']) : 'Acceso a NEXORA POS';
        $template = preg_replace('~<title>.*?</title>~s', '', $template);
        $template = preg_replace('~<meta\b[^>]*name=["\'](?:description|robots)["\'][^>]*>~i', '', $template);
        $head = '<title>'.$e($title).'</title><meta name="robots" content="'.($index ? 'index,follow' : 'noindex,nofollow').'"><meta name="description" content="'.$e($c['seo']['description']).'">';
        if ($public) {
            foreach (['og:title' => $title, 'og:description' => $c['seo']['description'], 'og:type' => 'website', 'og:locale' => 'es_CO'] as $key => $value) {
                $head .= '<meta property="'.$key.'" content="'.$e($value).'">';
            }
            if ($c['brand']['share_image']) {
                $head .= '<meta property="og:image" content="'.$e($c['brand']['share_image']).'">';
            }
            if ($c['seo']['site_url']) {
                $url = rtrim($c['seo']['site_url'], '/').(in_array($path, ['/sitio', '/comercial'], true) ? '/' : $path);
                $head .= '<link rel="canonical" href="'.$e($url).'"><meta property="og:url" content="'.$e($url).'">';
            }
            $structured = ['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => 'NEXORA POS', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'description' => $c['seo']['description']];
            if ($c['seo']['site_url']) {
                $structured['url'] = $c['seo']['site_url'];
            }
            $head .= '<script type="application/ld+json">'.json_encode($structured, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR).'</script>';
        }
        $template = str_replace('</head>', $head.'</head>', $template);
        $body = '<main style="max-width:1100px;margin:50px auto;padding:24px;font-family:system-ui;color:#0b1d36"><a href="/">NEXORA POS</a>';
        if (! $public) {
            $body .= '<h1>Acceso seguro al software</h1><p>Activa JavaScript para acceder a tu espacio de trabajo.</p>';
        } elseif ($legal) {
            $body .= '<h1>'.$e($legal[1]).'</h1><div style="white-space:pre-wrap">'.$e($c['legal'][$legal[0]] ?: 'Documento pendiente de publicacion.').'</div>';
        } else {
            $body .= '<h1>'.$e($c['hero']['title']).'</h1><p>'.$e($c['hero']['description']).'</p><a href="/demostracion">'.$e($c['hero']['primary_cta']).'</a>';
            if (in_array('features', $c['sections'], true)) {
                foreach ($c['features'] as $feature) {
                    $body .= '<section><h2>'.$e($feature['title']).'</h2><p>'.$e($feature['text']).'</p></section>';
                }
            }
            if (in_array('faq', $c['sections'], true)) {
                foreach ($c['faq'] as $faq) {
                    $body .= '<details><summary>'.$e($faq['title']).'</summary><p>'.$e($faq['text']).'</p></details>';
                }
            }
            $body .= '<noscript>Activa JavaScript para explorar las demostraciones y enviar una solicitud.</noscript>';
        }

        return str_replace('<div id="root"></div>', '<div id="root">'.$body.'</main></div>', $template);
    }

    public function asset(string $file)
    {
        $base = realpath(base_path('../frontend/dist/assets'));
        if (! $base || ! preg_match('/\A[a-zA-Z0-9_.-]+\.(?:js|css|woff2|png|jpg|svg|webp)\z/', $file)) {
            return response('', 404);
        }
        $path = realpath($base.DIRECTORY_SEPARATOR.$file);
        if (! $path || dirname($path) !== $base || ! is_file($path) || is_link($path)) {
            return response('', 404);
        }

        $mime = ['js' => 'text/javascript', 'css' => 'text/css', 'woff2' => 'font/woff2', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($file, PATHINFO_EXTENSION)];

        return response()->file($path, ['Content-Type' => $mime, 'Cache-Control' => 'public,max-age=31536000,immutable', 'X-Content-Type-Options' => 'nosniff']);
    }
}
