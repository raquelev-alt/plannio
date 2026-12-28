<?php

namespace App\Integrations\Contracts;

use App\Integrations\Data\OAuthTokens;

/** Cuentas publicitarias (Meta Ads y Google Ads). Los montos van en la moneda de la cuenta, no en céntimos. */
interface AdsConnector
{
    /**
     * @param  array<string,mixed>  $meta
     * @return list<array{external_id:string,name:string,objective:?string,status:string,daily_budget:?float,lifetime_budget:?float,start_on:?string,end_on:?string}>
     */
    public function campaigns(OAuthTokens $tokens, string $accountId, array $meta = []): array;

    /**
     * Resultados diarios por campaña.
     *
     * @param  array<string,mixed>  $meta
     * @return list<array{campaign_id:string,day:string,spend:float,impressions:int,reach:?int,clicks:int,conversions:?float,conversion_value:?float}>
     */
    public function campaignMetrics(OAuthTokens $tokens, string $accountId, \DateTimeImmutable $from, \DateTimeImmutable $to, array $meta = []): array;

    /** @param array<string,mixed> $meta */
    public function setCampaignStatus(OAuthTokens $tokens, string $accountId, string $campaignId, bool $active, array $meta = []): void;

    /** @param array<string,mixed> $meta */
    public function setDailyBudget(OAuthTokens $tokens, string $accountId, string $campaignId, float $amount, array $meta = []): void;

    /**
     * Crea la campaña en pausa. Devuelve su identificador en la plataforma.
     *
     * @param  array{name:string,objective:string,daily_budget:float}  $data
     * @param  array<string,mixed>  $meta
     */
    public function createCampaign(OAuthTokens $tokens, string $accountId, array $data, array $meta = []): string;

    /** @return array<string,string> objetivo => nombre para la pantalla */
    public function objectives(): array;
}
