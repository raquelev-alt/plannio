<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** PLA-05 · Solicitudes comerciales (demostración, contacto y contratación): se guardan y se avisan al CRM. */
final class Leads
{
    /** @param array<string,mixed> $d */
    public static function create(array $d, Request $request): object
    {
        $db = DB::connection('platform');

        return $db->transaction(function () use ($db, $d, $request) {
            $db->statement("SELECT pg_advisory_xact_lock(hashtext('plannio.leads.code'))");
            $n = (int) $db->selectOne("SELECT coalesce(max(substring(code from 3)::int), 0) + 1 AS n FROM leads WHERE code ~ '^L-[0-9]+$'")->n;
            $lead = $db->selectOne('INSERT INTO leads (code, kind, name, company, email, phone, brands_range, message, utm_source, utm_medium, utm_campaign, landing_page, marketing_opt_in, consent_at, consent_ip)
                VALUES (?,?,?,?,lower(?),?,?,?,?,?,?,?,?, now(), ?::inet) RETURNING id, code', ['L-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), $d['kind'], $d['name'], $d['company'] ?? null, $d['email'],
                $d['phone'] ?? null, $d['brands_range'] ?? null, $d['message'] ?? null, $d['utm_source'] ?? null, $d['utm_medium'] ?? null, $d['utm_campaign'] ?? null, $d['landing_page'] ?? null,
                ($d['marketing_opt_in'] ?? false) ? 'true' : 'false', $request->ip()]);
            $db->insert("INSERT INTO consent_log (subject_email, purpose, granted, text_shown, source, ip) VALUES (lower(?), 'privacy', true, ?, ?, ?::inet)",
                [$d['email'], 'Acepto la política de privacidad de Plannio.', 'formulario:'.$d['kind'], $request->ip()]);
            if ($d['marketing_opt_in'] ?? false) {
                $db->insert("INSERT INTO consent_log (subject_email, purpose, granted, text_shown, source, ip) VALUES (lower(?), 'newsletter', true, ?, ?, ?::inet)",
                    [$d['email'], 'Quiero recibir novedades de Plannio por correo.', 'formulario:'.$d['kind'], $request->ip()]);
            }
            $db->statement("INSERT INTO site_events_daily (day, kind, source, count) VALUES (current_date, 'form_started', ?, 1)
                ON CONFLICT (day, kind, path, source, campaign) DO UPDATE SET count = site_events_daily.count + 1", [$d['utm_source'] ?? 'direct']);
            CrmOutbox::push('lead.creado', ['codigo' => $lead->code, 'tipo' => $d['kind'], 'nombre' => $d['name'], 'empresa' => $d['company'] ?? null, 'correo' => mb_strtolower($d['email']),
                'telefono' => $d['phone'] ?? null, 'marcas' => $d['brands_range'] ?? null, 'utm' => array_filter(['source' => $d['utm_source'] ?? null, 'medium' => $d['utm_medium'] ?? null, 'campaign' => $d['utm_campaign'] ?? null])]);

            return $lead;
        });
    }
}
