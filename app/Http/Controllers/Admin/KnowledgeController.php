<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class KnowledgeController extends Controller
{
    public function index(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 2;
        $tid = call_user_func(['\\Auth', 'requireTenant'], $roleAdmin);

        $docs = \Db::all(
            'SELECT d.*, (SELECT COUNT(*) FROM `knowledge_chunks` c WHERE c.`document_id` = d.`id`) AS `chunk_count`
             FROM `knowledge_documents` d
             WHERE d.`tenant_id` = ? AND d.`deleted_at` IS NULL
             ORDER BY d.`id` DESC',
            [$tid]
        );

        $previewDoc = null;
        $previewChunks = [];
        $viewId = (int) $request->query('view', 0);
        if ($viewId > 0) {
            $previewDoc = \Db::one(
                'SELECT * FROM `knowledge_documents` WHERE `id` = ? AND `tenant_id` = ? AND `deleted_at` IS NULL',
                [$viewId, $tid]
            );
            if ($previewDoc !== null) {
                $previewChunks = \Db::all(
                    'SELECT * FROM `knowledge_chunks` WHERE `document_id` = ? AND `tenant_id` = ? ORDER BY `chunk_index` ASC',
                    [$viewId, $tid]
                );
            }
        }

        return view('admin.knowledge', compact('docs', 'previewDoc', 'previewChunks'));
    }

    public function action(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 2;
        $tid = call_user_func(['\\Auth', 'requireTenant'], $roleAdmin);

        $act = (string) $request->input('action', '');

        if ($act === 'create') {
            $title = trim((string) $request->input('title', ''));
            $content = trim((string) $request->input('content', ''));

            if ($request->hasFile('doc_file') && $request->file('doc_file')->isValid()) {
                $file = $request->file('doc_file');
                if ($title === '') {
                    $title = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                }
                $extracted = (string) file_get_contents($file->getRealPath());
                if ($extracted !== '') {
                    $content = $extracted;
                }
            }

            if ($title === '' || $content === '') {
                return redirect()->route('admin.knowledge')->with('error', 'Title and business content are required.');
            }

            $docId = \Db::insert(
                'INSERT INTO `knowledge_documents` (`tenant_id`, `title`, `source_type`, `is_active`, `created_at`, `updated_at`) VALUES (?, ?, ?, 1, NOW(), NOW())',
                [$tid, mb_substr($title, 0, 180), $request->hasFile('doc_file') ? 'file' : 'text']
            );


            $chunks = $this->splitIntoChunks($content, 750);
            foreach ($chunks as $idx => $chunkText) {
                \Db::exec(
                    'INSERT INTO `knowledge_chunks` (`tenant_id`, `document_id`, `chunk_index`, `content`, `created_at`) VALUES (?, ?, ?, ?, NOW())',
                    [$tid, $docId, $idx, $chunkText]
                );
            }

            return redirect()->route('admin.knowledge')->with('flash', 'Knowledge document indexed into ' . count($chunks) . ' searchable chunk(s).');
        }

        if ($act === 'toggle') {
            $id = (int) $request->input('id', 0);

            $doc = \Db::one('SELECT * FROM `knowledge_documents` WHERE `id` = ? AND `tenant_id` = ? AND `deleted_at` IS NULL', [$id, $tid]);
            if ($doc !== null) {
                $newStatus = ((int) ($doc['is_active'] ?? 1) === 1) ? 0 : 1;
                \Db::exec('UPDATE `knowledge_documents` SET `is_active` = ?, `updated_at` = NOW() WHERE `id` = ? AND `tenant_id` = ?', [$newStatus, $id, $tid]);
                return redirect()->route('admin.knowledge')->with('flash', 'Document status updated to ' . ($newStatus === 1 ? 'Active' : 'Disabled') . '.');
            }
        }


        if ($act === 'delete') {
            $id = (int) $request->input('id', 0);
            \Db::exec('DELETE FROM `knowledge_chunks` WHERE `document_id` = ? AND `tenant_id` = ?', [$id, $tid]);
            \Db::exec('UPDATE `knowledge_documents` SET `deleted_at` = NOW() WHERE `id` = ? AND `tenant_id` = ?', [$id, $tid]);
            return redirect()->route('admin.knowledge')->with('flash', 'Knowledge document removed.');
        }

        return redirect()->route('admin.knowledge');
    }

    private function splitIntoChunks(string $text, int $maxLength = 750): array
    {
        $text = preg_replace("/\r\n|\r/", "\n", trim($text));
        $paragraphs = preg_split("/\n\s*\n/", $text) ?: [$text];
        $chunks = [];
        $current = '';

        foreach ($paragraphs as $p) {
            $p = trim($p);
            if ($p === '') {
                continue;
            }
            if (mb_strlen($current . "\n\n" . $p) <= $maxLength) {
                $current = $current === '' ? $p : $current . "\n\n" . $p;
            } else {
                if ($current !== '') {
                    $chunks[] = $current;
                }
                if (mb_strlen($p) > $maxLength) {
                    foreach (mb_str_split($p, $maxLength) as $part) {
                        $chunks[] = trim($part);
                    }
                    $current = '';
                } else {
                    $current = $p;
                }
            }
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }
}
