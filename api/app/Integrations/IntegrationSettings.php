<?php

namespace App\Integrations;

use App\Support\TokenVault;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Credenciales y parámetros de cada red. Primero lo cargado en la Consola, en Integraciones; si no hay, lo del .env.
 * Las redes de un mismo proveedor (p. ej. Facebook, Instagram y Meta Ads) comparten una sola aplicación.
 */
final class IntegrationSettings
{
    public const GROUPS = [
        'meta' => ['facebook', 'instagram', 'meta_ads'],
        'google' => ['youtube', 'google_business', 'google_ads', 'ga4'],
        'tiktok' => ['tiktok'],
        'linkedin' => ['linkedin'],
    ];

    /** Permisos que Plannio pide y para qué sirve cada uno. «publish», «metrics» e «inbox» marcan qué deja de funcionar sin él. */
    public const PERMISSIONS = [
        'facebook' => [
            'pages_show_list' => ['Ver la lista de páginas que administras', 'base'],
            'pages_read_engagement' => ['Leer tus publicaciones, comentarios y reacciones', 'metrics'],
            'read_insights' => ['Leer las estadísticas de la página', 'metrics'],
            'pages_manage_posts' => ['Crear publicaciones en tu página', 'publish'],
            'pages_read_user_content' => ['Leer los comentarios de tu página', 'inbox'],
            'pages_manage_engagement' => ['Responder comentarios como la página', 'inbox'],
            'business_management' => ['Ver páginas que pertenecen a un portafolio comercial', 'base'],
        ],
        'instagram' => [
            'pages_show_list' => ['Ver las páginas vinculadas a tu Instagram', 'base'],
            'pages_read_engagement' => ['Leer los datos de la página vinculada', 'base'],
            'instagram_basic' => ['Leer el perfil y las publicaciones', 'base'],
            'instagram_manage_insights' => ['Leer las estadísticas de la cuenta', 'metrics'],
            'instagram_content_publish' => ['Publicar fotos, reels, carruseles e historias', 'publish'],
            'instagram_manage_comments' => ['Leer y responder comentarios', 'inbox'],
            'business_management' => ['Ver cuentas que pertenecen a un portafolio comercial', 'base'],
        ],
        'meta_ads' => [
            'ads_read' => ['Leer campañas, gasto y resultados', 'metrics'],
            'ads_management' => ['Crear campañas, pausarlas y cambiar presupuestos', 'publish'],
            'business_management' => ['Ver cuentas publicitarias de un portafolio comercial', 'base'],
        ],
        'tiktok' => [
            'user.info.basic' => ['Leer el nombre y la foto de la cuenta', 'base'],
            'user.info.profile' => ['Leer el nombre de usuario', 'base'],
            'user.info.stats' => ['Leer seguidores y totales', 'metrics'],
            'video.list' => ['Leer tus videos y sus resultados', 'metrics'],
            'video.publish' => ['Publicar videos y fotos', 'publish'],
        ],
        'linkedin' => [
            'rw_organization_admin' => ['Ver las páginas que administras y sus estadísticas', 'metrics'],
            'r_organization_social' => ['Leer las publicaciones de la página', 'metrics'],
            'w_organization_social' => ['Publicar en la página de empresa', 'publish'],
        ],
        'youtube' => [
            'https://www.googleapis.com/auth/youtube.readonly' => ['Ver tu canal y tus videos', 'base'],
            'https://www.googleapis.com/auth/yt-analytics.readonly' => ['Leer las estadísticas del canal', 'metrics'],
            'https://www.googleapis.com/auth/youtube.upload' => ['Subir videos a tu canal', 'publish'],
            'https://www.googleapis.com/auth/youtube.force-ssl' => ['Leer y responder comentarios', 'inbox'],
        ],
        'google_business' => [
            'https://www.googleapis.com/auth/business.manage' => ['Ver tus fichas, publicar novedades, responder reseñas y leer sus resultados', 'publish'],
        ],
        'google_ads' => [
            'https://www.googleapis.com/auth/adwords' => ['Leer y administrar tus campañas', 'publish'],
        ],
        'ga4' => [
            'https://www.googleapis.com/auth/analytics.readonly' => ['Leer el tráfico de tu sitio', 'metrics'],
        ],
    ];

    /** Dirección de ejemplo que trae el esquema inicial: equivale a «sin configurar». */
    private const SEEDED_HOST = 'gestiones.intelectalab.com';

    public function __construct(private readonly TokenVault $vault) {}

    public static function groupOf(string $platform): ?string
    {
        foreach (self::GROUPS as $g => $platforms) {
            if (in_array($platform, $platforms, true)) {
                return $g;
            }
        }

        return null;
    }

    public static function redirectUri(string $group): string
    {
        return rtrim((string) config('plannio.urls.app'), '/')."/conexiones/callback/$group";
    }

    /** @return array<string,mixed> parámetros de la red, con client_secret descifrado */
    public function for(string $platform, ?ConnectionInterface $db = null): array
    {
        $db ??= DB::connection();
        $s = (array) $db->selectOne('SELECT * FROM integration_settings WHERE platform_code = ?', [$platform]);
        $group = self::groupOf($platform);
        $env = $group !== null ? (array) config("plannio.platforms.$group") : [];
        $secrets = $this->vault->integrationSecrets($platform, $db);
        // El ID y el secreto van siempre juntos: nunca se mezcla uno de la consola con otro del .env.
        $stored = ! empty($s['client_id']) && ! empty($secrets['client_secret']);
        $s['client_id'] = $stored ? $s['client_id'] : ($env['client_id'] ?? null);
        $s['client_secret'] = $stored ? $secrets['client_secret'] : ($env['client_secret'] ?? null);
        $s['source'] = $stored ? 'consola' : (! empty($s['client_id']) && ! empty($s['client_secret']) ? 'env' : null);
        $s['extra_secrets'] = $secrets['extra_secrets'] ?? [];
        $s['extra_settings'] = is_string($s['extra_settings'] ?? null) ? (json_decode($s['extra_settings'], true) ?: []) : [];
        if (! empty($env['ads_login_customer_id'])) {
            $s['extra_settings'] += ['login_customer_id' => $env['ads_login_customer_id']];
        }
        $s['api_version'] = ($s['api_version'] ?? null) ?: ($env['api_version'] ?? null);
        $custom = $s['redirect_uri'] ?? null;
        $s['redirect_uri'] = $custom && parse_url($custom, PHP_URL_HOST) !== self::SEEDED_HOST ? $custom : ($group !== null ? self::redirectUri($group) : $custom);
        $s['scopes'] = array_keys(self::PERMISSIONS[$platform] ?? []);

        return $s;
    }

    /** Permisos indispensables que la persona no aceptó. @param list<string> $granted @return list<array{scope:string,label:string,kind:string}> */
    public static function missing(string $platform, array $granted): array
    {
        $out = [];
        foreach (self::PERMISSIONS[$platform] ?? [] as $scope => [$label, $kind]) {
            if ($kind !== 'base' && ! in_array($scope, $granted, true)) {
                $out[] = ['scope' => $scope, 'label' => $label, 'kind' => $kind];
            }
        }

        return $out;
    }
}
