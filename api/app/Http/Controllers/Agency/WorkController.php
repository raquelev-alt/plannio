<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** EQP-01/02, MED-01..03, NOT-01, NOT-03 · Tareas, biblioteca, avisos y búsqueda. */
final class WorkController extends Controller
{
    // ---- Tareas ---------------------------------------------------------------------------
    public function tasks(Request $request): JsonResponse
    {
        $this->need('content.create');
        [$where, $args] = $this->access()->brandFilter('t.brand_id');
        $rows = DB::select("SELECT t.id, t.brand_id, b.name AS brand_name, t.title, t.description, t.status, t.assignee_id, p.name AS assignee_name, t.due_on,
              t.position, t.lock_version, (t.due_on < current_date AND t.status <> 'done') AS overdue
            FROM tasks t LEFT JOIN brands b ON b.id = t.brand_id LEFT JOIN tenant_people() p ON p.membership_id = t.assignee_id
            WHERE (t.brand_id IS NULL OR $where) ORDER BY t.status, t.position, t.created_at", $args);
        $mine = (int) DB::selectOne("SELECT count(*) AS n FROM tasks WHERE assignee_id = ? AND status <> 'done'", [$this->access()->membershipId])->n;

        return response()->json(['data' => $rows, 'mine_open' => $mine]);
    }

    public function storeTask(Request $request): JsonResponse
    {
        $this->need('content.create');
        $d = $this->taskData($request);
        $pos = (int) DB::selectOne("SELECT coalesce(max(position), 0) + 1 AS p FROM tasks WHERE status = 'todo'")->p;
        $row = DB::selectOne('INSERT INTO tasks (tenant_id, brand_id, title, description, assignee_id, due_on, position, created_by) VALUES (?,?,?,?,?,?,?,?) RETURNING *',
            [$this->access()->tenantId, $d['brand_id'] ?? null, $d['title'], $d['description'] ?? null, $d['assignee_id'] ?? null, $d['due_on'] ?? null, $pos, $this->access()->membershipId]);
        if (! empty($d['assignee_id']) && $d['assignee_id'] !== $this->access()->membershipId) {
            \App\Support\Notify::membership($d['assignee_id'], 'task_assigned', 'Te asignaron una tarea', $d['title'], '/app/tareas');
        }

        return response()->json($row, 201);
    }

    public function updateTask(Request $request, string $task): JsonResponse
    {
        $this->need('content.create');
        $t = $this->task($task);
        $d = $this->taskData($request, true) + $request->validate(['status' => ['sometimes', 'in:todo,doing,review,done'], 'position' => ['sometimes', 'integer', 'min:0'], 'lock_version' => ['required', 'integer']]);
        $n = DB::update('UPDATE tasks SET title = ?, description = ?, brand_id = ?, assignee_id = ?, due_on = ?, status = ?, position = ? WHERE id = ? AND lock_version = ?', [
            $d['title'] ?? $t->title, array_key_exists('description', $d) ? $d['description'] : $t->description,
            array_key_exists('brand_id', $d) ? $d['brand_id'] : $t->brand_id, array_key_exists('assignee_id', $d) ? $d['assignee_id'] : $t->assignee_id,
            array_key_exists('due_on', $d) ? $d['due_on'] : $t->due_on, $d['status'] ?? $t->status, $d['position'] ?? $t->position, $t->id, $d['lock_version']]);
        abort_if($n === 0, 409, 'Otra persona movió esta tarea. Recarga el tablero.');

        return response()->json(DB::selectOne('SELECT * FROM tasks WHERE id = ?', [$t->id]));
    }

    public function destroyTask(string $task): JsonResponse
    {
        $this->need('content.create');
        $t = $this->task($task);
        DB::delete('DELETE FROM tasks WHERE id = ?', [$t->id]);
        Audit::log('task.deleted', 'task', $t->id, ['title' => $t->title]);

        return response()->json(['ok' => true]);
    }

    private function task(string $id): object
    {
        $t = DB::selectOne('SELECT * FROM tasks WHERE id = ?', [self::uuidOr404($id)]);
        abort_if($t === null, 404, 'No encontramos esta tarea.');
        if ($t->brand_id !== null) {
            $this->needBrand('content.create', $t->brand_id, 'work');
        }

        return $t;
    }

    /** @return array<string,mixed> */
    private function taskData(Request $request, bool $partial = false): array
    {
        $d = $request->validate([
            'title' => [$partial ? 'sometimes' : 'required', 'string', 'min:2', 'max:200'], 'description' => ['nullable', 'string', 'max:4000'],
            'brand_id' => ['nullable', 'uuid'], 'assignee_id' => ['nullable', 'uuid'], 'due_on' => ['nullable', 'date'],
        ], ['title.required' => 'Escribe el título de la tarea.']);
        if (! empty($d['brand_id'])) {
            $this->needBrand('content.create', $d['brand_id'], 'work');
        }
        if (! empty($d['assignee_id'])) {
            abort_if(DB::selectOne("SELECT 1 AS x FROM tenant_people() WHERE membership_id = ? AND audience = 'agency' AND status = 'active'", [$d['assignee_id']]) === null, 422, 'La persona asignada no pertenece al equipo.');
        }

        return $d;
    }

    // ---- Biblioteca -------------------------------------------------------------------------
    public function media(Request $request): JsonResponse
    {
        $this->need('brands.view');
        $q = $request->validate(['brand_id' => ['nullable', 'uuid'], 'kind' => ['nullable', 'in:image,video'], 'q' => ['nullable', 'string', 'max:80']]);
        [$where, $args] = $this->access()->brandFilter('ma.brand_id');
        $sql = "SELECT ma.id, ma.brand_id, b.name AS brand_name, ma.name, ma.kind, ma.source, ma.width, ma.height, ma.created_at, f.size_bytes, f.mime_type
            FROM media_assets ma JOIN brands b ON b.id = ma.brand_id JOIN files f ON f.id = ma.file_id WHERE ma.deleted_at IS NULL AND $where";
        foreach (['brand_id' => 'ma.brand_id = ?', 'kind' => 'ma.kind = ?'] as $k => $c) {
            if (! empty($q[$k])) {
                $sql .= " AND $c";
                $args[] = $q[$k];
            }
        }
        if (! empty($q['q'])) {
            $sql .= ' AND ma.name ILIKE ?';
            $args[] = '%'.addcslashes($q['q'], '%_\\').'%';
        }

        return response()->json(['data' => DB::select($sql.' ORDER BY ma.created_at DESC LIMIT 200', $args)]);
    }

    public function uploadMedia(Request $request): JsonResponse
    {
        $d = $request->validate([
            'brand_id' => ['required', 'uuid'],
            // Tipos permitidos por contenido real del archivo (no por la extensión que envía el navegador).
            'file' => ['required', 'file', 'max:51200', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/quicktime'],
        ], ['file.mimetypes' => 'Formato no admitido. Sube una imagen (JPG, PNG, WebP) o un video (MP4, MOV).', 'file.max' => 'El archivo supera los 50 MB.']);
        $this->needBrand('media.import', $d['brand_id'], 'work');
        $file = $request->file('file');
        $mime = (string) $file->getMimeType();
        $kind = str_starts_with($mime, 'video/') ? 'video' : 'image';
        $disk = (string) config('filesystems.default');
        $tenant = $this->access()->tenantId;
        $path = "agencias/$tenant/marcas/{$d['brand_id']}/".Str::uuid().'.'.($file->guessExtension() ?: 'bin');
        Storage::disk($disk)->put($path, (string) file_get_contents($file->getRealPath()));
        [$w, $h] = $kind === 'image' ? (@getimagesize($file->getRealPath()) ?: [null, null]) : [null, null];
        $fileId = DB::selectOne("INSERT INTO files (tenant_id, disk, path, original_name, mime_type, size_bytes, checksum_sha256, source, uploaded_by) VALUES (?,?,?,?,?,?,?,'upload',?) RETURNING id",
            [$tenant, $disk, $path, mb_substr($file->getClientOriginalName(), 0, 200), $mime, $file->getSize(), hash_file('sha256', $file->getRealPath()), $this->access()->membershipId])->id;
        $row = DB::selectOne("INSERT INTO media_assets (tenant_id, brand_id, file_id, source, name, kind, width, height, created_by) VALUES (?,?,?,'upload',?,?,?,?,?) RETURNING id, name, kind",
            [$tenant, $d['brand_id'], $fileId, mb_substr(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 0, 120) ?: 'Archivo', $kind, $w, $h, $this->access()->membershipId]);

        return response()->json($row, 201);
    }

    public function mediaFile(string $asset): \Symfony\Component\HttpFoundation\Response
    {
        $m = DB::selectOne('SELECT ma.brand_id, f.disk, f.path, f.mime_type FROM media_assets ma JOIN files f ON f.id = ma.file_id WHERE ma.id = ? AND ma.deleted_at IS NULL', [self::uuidOr404($asset)]);
        abort_if($m === null, 404, 'No encontramos este archivo.');
        $this->needBrand('brands.view', $m->brand_id);
        abort_unless(Storage::disk($m->disk)->exists($m->path), 404, 'No encontramos este archivo.');

        return response(Storage::disk($m->disk)->get($m->path), 200, ['Content-Type' => $m->mime_type, 'Content-Security-Policy' => "default-src 'none'", 'X-Content-Type-Options' => 'nosniff']);
    }

    public function destroyMedia(string $asset): JsonResponse
    {
        $m = DB::selectOne('SELECT id, brand_id, name FROM media_assets WHERE id = ? AND deleted_at IS NULL', [self::uuidOr404($asset)]);
        abort_if($m === null, 404, 'No encontramos este archivo.');
        $this->needBrand('media.import', $m->brand_id, 'work');
        abort_if(DB::selectOne("SELECT 1 AS x FROM content_item_media cim JOIN content_items ci ON ci.id = cim.content_item_id WHERE cim.media_asset_id = ? AND ci.deleted_at IS NULL AND ci.status NOT IN ('cancelled','published')", [$m->id]) !== null,
            422, 'Este archivo está en uso en una publicación pendiente.');
        DB::update('UPDATE media_assets SET deleted_at = now() WHERE id = ?', [$m->id]);
        Audit::log('media.deleted', 'media_asset', $m->id, ['name' => $m->name]);

        return response()->json(['ok' => true, 'undo' => "/media/{$m->id}/restore"]);
    }

    public function restoreMedia(string $asset): JsonResponse
    {
        $m = DB::selectOne('SELECT id, brand_id FROM media_assets WHERE id = ?', [self::uuidOr404($asset)]);
        abort_if($m === null, 404, 'No encontramos este archivo.');
        $this->needBrand('media.import', $m->brand_id, 'work');
        DB::update('UPDATE media_assets SET deleted_at = NULL WHERE id = ?', [$m->id]);

        return response()->json(['ok' => true]);
    }

    // ---- Avisos y búsqueda ------------------------------------------------------------------
    public function notifications(): JsonResponse
    {
        $rows = DB::select('SELECT id, kind, title, body, link, read_at, created_at FROM notifications WHERE membership_id = ? ORDER BY created_at DESC LIMIT 50', [$this->access()->membershipId]);

        return response()->json(['data' => $rows, 'unread' => count(array_filter($rows, fn ($r) => $r->read_at === null))]);
    }

    public function readNotifications(Request $request): JsonResponse
    {
        $d = $request->validate(['id' => ['nullable', 'uuid']]);
        if (! empty($d['id'])) {
            DB::update('UPDATE notifications SET read_at = now() WHERE id = ? AND membership_id = ? AND read_at IS NULL', [$d['id'], $this->access()->membershipId]);
        } else {
            DB::update('UPDATE notifications SET read_at = now() WHERE membership_id = ? AND read_at IS NULL', [$this->access()->membershipId]);
        }

        return response()->json(['ok' => true]);
    }

    public function search(Request $request): JsonResponse
    {
        $this->need('brands.view');
        $d = $request->validate(['q' => ['required', 'string', 'min:2', 'max:80']]);
        $like = '%'.addcslashes($d['q'], '%_\\').'%';
        [$wb, $ab] = $this->access()->brandFilter('b.id');
        [$wc, $ac] = $this->access()->brandFilter('ci.brand_id');
        $client = $this->access()->isClient() ? " AND ci.status NOT IN ('draft','cancelled')" : '';

        return response()->json([
            'brands' => DB::select("SELECT b.id, b.name, b.sector FROM brands b WHERE b.deleted_at IS NULL AND b.name ILIKE ? AND $wb ORDER BY b.name LIMIT 8", array_merge([$like], $ab)),
            'content' => DB::select("SELECT ci.id, ci.title, ci.status, b.name AS brand_name FROM content_items ci JOIN brands b ON b.id = ci.brand_id
                WHERE ci.deleted_at IS NULL AND (ci.title ILIKE ? OR ci.base_text ILIKE ?) AND $wc $client ORDER BY ci.created_at DESC LIMIT 8", array_merge([$like, $like], $ac)),
        ]);
    }
}
