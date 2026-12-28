<?php

namespace App\Publishing;

use App\Integrations\ConnectorRegistry;
use App\Integrations\IntegrationSettings;
use App\Media\MediaFile;
use App\Support\TokenVault;
use Illuminate\Support\Facades\DB;

/** Dice si una cuenta puede publicar de verdad y, si no, qué falta y quién lo resuelve. No llama a la red. */
final class Readiness
{
    /** @var array<string,array<string,mixed>> */
    private array $settings = [];

    public function __construct(private readonly ConnectorRegistry $registry, private readonly IntegrationSettings $integrations) {}

    /** @param bool $photos la publicación lleva fotos: algunas redes las descargan desde Internet
     * @return array{code:string,message:string}|null */
    public function blocker(string $accountId, bool $photos = false): ?array
    {
        if ($this->registry->forcesFake()) {
            return null;
        }
        $a = DB::selectOne('SELECT sa.platform_code, p.name AS platform, p.supports_publish, sa.display_name, sa.status, sa.deleted_at, ac.scopes
            FROM social_accounts sa JOIN platforms p ON p.code = sa.platform_code LEFT JOIN account_credentials ac ON ac.social_account_id = sa.id WHERE sa.id = ?', [$accountId]);
        if ($a === null || $a->deleted_at !== null) {
            return ['code' => 'account_gone', 'message' => 'La cuenta ya no está conectada. Edita la publicación y elige otra.'];
        }
        if (! $a->supports_publish) {
            return ['code' => 'unsupported', 'message' => "{$a->platform} no permite publicar."];
        }
        $s = $this->settings[$a->platform_code] ??= $this->integrations->for($a->platform_code);
        if (! $this->registry->isLive($a->platform_code, $s)) {
            return ['code' => 'not_configured', 'message' => "Falta registrar la aplicación de {$a->platform}. Quien administra la plataforma debe cargar su ID y su secreto en la Consola, en Integraciones."];
        }
        $scopes = TokenVault::scopes($a->scopes);
        if ($a->scopes === null || $scopes === ['fake']) {
            return ['code' => 'sample_account', 'message' => "«{$a->display_name}» es una cuenta de ejemplo: no está conectada con {$a->platform}. Conecta la cuenta real en Conexiones para poder publicar."];
        }
        if (in_array($a->status, ['expired', 'revoked'], true)) {
            return ['code' => 'reconnect', 'message' => "El acceso a «{$a->display_name}» venció o se retiró. Vuelve a conectarla en Conexiones."];
        }
        $missing = array_filter(IntegrationSettings::missing($a->platform_code, $scopes), fn ($m) => $m['kind'] === 'publish');
        if ($missing !== []) {
            return ['code' => 'missing_permission', 'message' => "«{$a->display_name}» está conectada, pero sin permiso para publicar. Falta: ".implode(', ', array_map(fn ($m) => mb_strtolower($m['label'])." ({$m['scope']})", $missing)).'. Vuelve a conectarla y acepta ese permiso.'];
        }

        if ($photos && in_array($a->platform_code, ['instagram', 'tiktok', 'google_business'], true) && MediaFile::publicBase() === null) {
            return ['code' => 'no_public_url', 'message' => MediaFile::needsPublicBase($a->platform)];
        }

        return null;
    }
}
