<?php

namespace App\Integrations;

/** Qué hay que hacer en el portal de cada proveedor antes de conectar clientes. Revisado en la documentación oficial en diciembre de 2026. */
final class Requirements
{
    /** @return array{provider:string,portal:string,portal_url:string,id_label:string,secret_label:string,steps:list<string>,reviews:list<string>} */
    public static function for(string $group): array
    {
        return match ($group) {
            'meta' => ['provider' => 'Meta', 'portal' => 'Meta for Developers', 'portal_url' => 'https://developers.facebook.com/apps/', 'id_label' => 'Identificador de la app', 'secret_label' => 'Clave secreta de la app',
                'steps' => ['Crea una app de tipo Empresa y agrega Inicio de sesión con Facebook para empresas.', 'En los ajustes de inicio de sesión, pega la dirección de retorno en «URI de redireccionamiento de OAuth válidos».', 'Copia el identificador y la clave secreta desde Configuración → Básica.'],
                'reviews' => ['Verificación del negocio en Meta Business.', 'Revisión de la app con acceso avanzado para cada permiso. Sin ella solo se conectan personas con un rol en la app.', 'Para leer y responder comentarios: pages_read_user_content, pages_manage_engagement e instagram_manage_comments.', 'Para crear anuncios con muchas cuentas: acceso avanzado a ads_management.']],
            'google' => ['provider' => 'Google', 'portal' => 'Google Cloud', 'portal_url' => 'https://console.cloud.google.com/apis/credentials', 'id_label' => 'ID de cliente', 'secret_label' => 'Secreto del cliente',
                'steps' => ['Crea un proyecto y activa YouTube Data API v3, YouTube Analytics API, las API de Business Profile y Google Ads API.', 'Configura la pantalla de consentimiento y crea un ID de cliente OAuth de tipo Aplicación web.', 'Pega la dirección de retorno en «URI de redireccionamiento autorizados».'],
                'reviews' => ['Verificación de la app por Google (permisos sensibles). Sin ella solo entran los usuarios de prueba que registres.', 'Para leer y responder comentarios de YouTube: permiso youtube.force-ssl.', 'YouTube: auditoría de cumplimiento. Los proyectos sin auditar solo pueden subir videos en privado.', 'Business Profile: formulario de acceso a la API; hasta su aprobación la cuota es 0.', 'Google Ads: el proyecto necesita nivel de acceso Explorer, Basic o Standard.']],
            'tiktok' => ['provider' => 'TikTok', 'portal' => 'TikTok for Developers', 'portal_url' => 'https://developers.tiktok.com/apps/', 'id_label' => 'Client key', 'secret_label' => 'Client secret',
                'steps' => ['Crea una app y agrega Login Kit y Content Posting API con publicación directa.', 'Registra la dirección de retorno (debe ser https).', 'Verifica el dominio de PLANNIO_MEDIA_PUBLIC_URL para poder publicar fotos.'],
                'reviews' => ['Revisión de la app para salir del modo de pruebas.', 'Auditoría de Content Posting API. Sin ella TikTok solo publica como «Solo yo».']],
            default => ['provider' => 'LinkedIn', 'portal' => 'LinkedIn Developers', 'portal_url' => 'https://www.linkedin.com/developers/apps', 'id_label' => 'Client ID', 'secret_label' => 'Primary client secret',
                'steps' => ['Crea una app asociada a una página de empresa verificada.', 'Solicita el producto Community Management API.', 'En Auth, pega la dirección de retorno en «Authorized redirect URLs».'],
                'reviews' => ['Aprobación de Community Management API: primero nivel de desarrollo y luego estándar.']],
        };
    }
}
