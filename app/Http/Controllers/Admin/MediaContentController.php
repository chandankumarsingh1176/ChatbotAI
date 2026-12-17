<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class MediaContentController extends Controller
{
    public function index(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 2;
        $tid = call_user_func(['\\Auth', 'requireTenant'], $roleAdmin);

        $items = \Db::all(
            'SELECT * FROM `bot_media_contents` WHERE `tenant_id` = ? AND `deleted_at` IS NULL ORDER BY `id` DESC',
            [$tid]
        );
        $s = \Settings::all($tid);

        return view('admin.media', compact('items', 's'));
    }

    public function action(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 2;
        $tid = call_user_func(['\\Auth', 'requireTenant'], $roleAdmin);

        $act = (string) $request->input('action', '');

        if ($act === 'toggle_channels') {
            \Settings::set($tid, 'enable_media_text', $request->has('enable_media_text') ? '1' : '0');
            \Settings::set($tid, 'enable_media_image', $request->has('enable_media_image') ? '1' : '0');
            \Settings::set($tid, 'enable_media_video', $request->has('enable_media_video') ? '1' : '0');
            \Settings::set($tid, 'enable_media_pdf', $request->has('enable_media_pdf') ? '1' : '0');
            call_user_func(['\\Auth', 'flash'], 'success', 'Media content channel controls updated.');
            return redirect()->route('admin.media');
        }

        if ($act === 'create') {
            $type = (string) $request->input('media_type', 'text');
            $title = trim((string) $request->input('title', ''));
            $description = trim((string) $request->input('description', ''));
            $keywords = trim((string) $request->input('keywords', ''));

            if (!in_array($type, ['text', 'image', 'video', 'pdf'], true)) {
                $type = 'text';
            }

            if ($title === '') {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Title is required.');
                return redirect()->route('admin.media');
            }

            $filePath = null;
            $durationSec = null;

            if ($type !== 'text') {
                if (!$request->hasFile('media_file') || !$request->file('media_file')->isValid()) {
                    call_user_func(['\\Auth', 'flash'], 'danger', 'Please upload a valid ' . strtoupper($type) . ' file.');
                    return redirect()->route('admin.media');
                }

                $file = $request->file('media_file');
                $ext = strtolower($file->getClientOriginalExtension());

                $allowed = [
                    'image' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
                    'video' => ['mp4', 'webm', 'mov'],
                    'pdf' => ['pdf'],
                ];

                if (!in_array($ext, $allowed[$type], true)) {
                    call_user_func(['\\Auth', 'flash'], 'danger', 'Unsupported file format for ' . strtoupper($type) . '.');
                    return redirect()->route('admin.media');
                }

                if ($type === 'video') {
                    $durationSec = $this->extractVideoDurationSeconds($file->getRealPath());
                    $clientDuration = (int) $request->input('client_duration', 0);
                    if ($durationSec === null && $clientDuration > 0) {
                        $durationSec = $clientDuration;
                    }
                    if ($durationSec !== null && $durationSec > 30) {
                        call_user_func(['\\Auth', 'flash'], 'danger', 'Videos must not exceed 30 seconds (uploaded video is ' . $durationSec . 's).');
                        return redirect()->route('admin.media');
                    }
                }

                $dir = public_path('uploads/media/' . $tid);
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }

                $safeName = time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                $file->move($dir, $safeName);
                $filePath = 'uploads/media/' . $tid . '/' . $safeName;
            } elseif ($description === '') {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Text content description is required.');
                return redirect()->route('admin.media');
            }

            \Db::exec(
                'INSERT INTO `bot_media_contents` (`tenant_id`, `media_type`, `title`, `description`, `keywords`, `file_path`, `duration_sec`, `is_active`, `is_approved`, `created_at`, `updated_at`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1, 1, NOW(), NOW())',
                [
                    $tid,
                    $type,
                    mb_substr($title, 0, 180),
                    $description !== '' ? $description : null,
                    $keywords !== '' ? mb_substr($keywords, 0, 500) : null,
                    $filePath,
                    $durationSec,
                ]
            );

            call_user_func(['\\Auth', 'flash'], 'success', 'Media content added and approved.');
            return redirect()->route('admin.media');
        }

        if ($act === 'toggle_active') {
            $id = (int) $request->input('id', 0);
            $row = \Db::one('SELECT * FROM `bot_media_contents` WHERE `id` = ? AND `tenant_id` = ? AND `deleted_at` IS NULL', [$id, $tid]);
            if ($row !== null) {
                $next = ((int) $row['is_active'] === 1) ? 0 : 1;
                \Db::exec('UPDATE `bot_media_contents` SET `is_active` = ?, `updated_at` = NOW() WHERE `id` = ? AND `tenant_id` = ?', [$next, $id, $tid]);
                call_user_func(['\\Auth', 'flash'], 'success', 'Content status updated.');
            }
            return redirect()->route('admin.media');
        }

        if ($act === 'toggle_approve') {
            $id = (int) $request->input('id', 0);
            $row = \Db::one('SELECT * FROM `bot_media_contents` WHERE `id` = ? AND `tenant_id` = ? AND `deleted_at` IS NULL', [$id, $tid]);
            if ($row !== null) {
                $next = ((int) $row['is_approved'] === 1) ? 0 : 1;
                \Db::exec('UPDATE `bot_media_contents` SET `is_approved` = ?, `updated_at` = NOW() WHERE `id` = ? AND `tenant_id` = ?', [$next, $id, $tid]);
                call_user_func(['\\Auth', 'flash'], 'success', 'Content approval updated.');
            }
            return redirect()->route('admin.media');
        }

        if ($act === 'delete') {
            $id = (int) $request->input('id', 0);
            $row = \Db::one('SELECT * FROM `bot_media_contents` WHERE `id` = ? AND `tenant_id` = ? AND `deleted_at` IS NULL', [$id, $tid]);
            if ($row !== null) {
                if (!empty($row['file_path'])) {
                    $full = public_path((string) $row['file_path']);
                    if (is_file($full)) {
                        @unlink($full);
                    }
                }
                \Db::exec('UPDATE `bot_media_contents` SET `deleted_at` = NOW() WHERE `id` = ? AND `tenant_id` = ?', [$id, $tid]);
                call_user_func(['\\Auth', 'flash'], 'success', 'Media content deleted.');
            }
            return redirect()->route('admin.media');
        }

        return redirect()->route('admin.media');
    }

    private function extractVideoDurationSeconds(string $path): ?int
    {
        if (!is_file($path)) {
            return null;
        }
        $data = @file_get_contents($path, false, null, 0, 1024 * 1024);
        if ($data === false) {
            return null;
        }
        $pos = strpos($data, 'mvhd');
        if ($pos !== false && strlen($data) >= $pos + 24) {
            $version = ord($data[$pos + 4]);
            if ($version === 0) {
                $timescale = unpack('N', substr($data, $pos + 16, 4))[1] ?? 0;
                $duration = unpack('N', substr($data, $pos + 20, 4))[1] ?? 0;
                if ($timescale > 0 && $duration > 0) {
                    return (int) ceil($duration / $timescale);
                }
            }
        }
        return null;
    }
}
