<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class KnowledgeController extends Controller
{
    private function chunkText(string $text, int $maxLength = 650): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return [];
        }
        $paragraphs = preg_split('/\n{2,}/', $text) ?: [$text];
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
                    $sentences = preg_split('/(?<=[.!?।])\s+/u', $p) ?: [$p];
                    $sub = '';
                    foreach ($sentences as $s) {
                        if (mb_strlen($sub . ' ' . $s) <= $maxLength) {
                            $sub = $sub === '' ? $s : $sub . ' ' . $s;
                        } else {
                            if ($sub !== '') {
                                $chunks[] = $sub;
                            }
                            $sub = mb_substr($s, 0, $maxLength);
                        }
                    }
                    $current = $sub;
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

    private function extractKeywords(string $text): string
    {
        $clean = mb_strtolower(preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text));
        $words = array_filter(explode(' ', $clean), static fn (string $w): bool => mb_strlen($w) >= 3);
        $unique = array_slice(array_unique($words), 0, 40);
        return implode(' ', $unique);
    }

    public function index(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 2;
        $tid = call_user_func(['\\Auth', 'requireTenant'], $roleAdmin);

        $editId = (int) $request->query('edit', 0);
        $editDoc = null;
        if ($editId > 0) {
            $editDoc = \Db::one('SELECT * FROM `knowledge_documents` WHERE `id` = ? AND `tenant_id` = ? AND `deleted_at` IS NULL', [$editId, $tid]);
            if ($editDoc === null) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Document not found.');
                return redirect()->route('admin.knowledge');
            }
        }

        $documents = \Db::all(
            'SELECT d.*, (SELECT COUNT(*) FROM `knowledge_chunks` c WHERE c.`document_id` = d.`id`) AS `chunk_count`
             FROM `knowledge_documents` d WHERE d.`tenant_id` = ? AND d.`deleted_at` IS NULL ORDER BY d.`id` DESC',
            [$tid]
        );

        return view('admin.knowledge', compact('documents', 'editDoc'));
    }

    public function action(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 2;
        $tid = call_user_func(['\\Auth', 'requireTenant'], $roleAdmin);
        $me = call_user_func(['\\Auth', 'id']);

        $action = (string) $request->input('action', '');

        if ($action === 'save') {
            $id = (int) $request->input('id', 0);
            $title = trim((string) $request->input('title', ''));
            $category = trim((string) $request->input('category', ''));
            $content = trim((string) $request->input('raw_content', ''));
            $isActive = $request->boolean('is_active') ? 1 : 0;
            $sourceType = 'text';

            if ($request->hasFile('doc_file') && $request->file('doc_file')->isValid()) {
                $file = $request->file('doc_file');
                $ext = strtolower($file->getClientOriginalExtension());
                if (!in_array($ext, ['txt', 'md', 'csv', 'json'], true)) {
                    call_user_func(['\\Auth', 'flash'], 'danger', 'Supported file formats: .txt, .md, .csv, .json');
                    return redirect()->route('admin.knowledge');
                }
                $fileContent = (string) file_get_contents($file->getRealPath());
                if ($fileContent !== '') {
                    $content = trim($fileContent);
                    $sourceType = $ext;
                    if ($title === '') {
                        $title = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                    }
                }
            }

            if ($title === '' || $content === '') {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Title and business knowledge content are required.');
                return redirect()->route('admin.knowledge');
            }

            $pdo = \Db::pdo();
            $pdo->beginTransaction();
            try {
                if ($id > 0) {
                    \Db::exec(
                        'UPDATE `knowledge_documents` SET `title` = ?, `category` = ?, `raw_content` = ?, `is_active` = ?, `updated_at` = NOW() WHERE `id` = ? AND `tenant_id` = ?',
                        [mb_substr($title, 0, 200), $category !== '' ? mb_substr($category, 0, 100) : null, $content, $isActive, $id, $tid]
                    );
                    \Db::exec('DELETE FROM `knowledge_chunks` WHERE `document_id` = ? AND `tenant_id` = ?', [$id, $tid]);
                } else {
                    $id = \Db::insert(
                        'INSERT INTO `knowledge_documents` (`tenant_id`, `title`, `category`, `source_type`, `raw_content`, `is_active`, `created_at`, `updated_at`)
                         VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())',
                        [$tid, mb_substr($title, 0, 200), $category !== '' ? mb_substr($category, 0, 100) : null, $sourceType, $content, $isActive]
                    );
                }

                $chunks = $this->chunkText($content);
                foreach ($chunks as $idx => $chunkText) {
                    $kw = $this->extractKeywords($title . ' ' . $category . ' ' . $chunkText);
                    \Db::exec(
                        'INSERT INTO `knowledge_chunks` (`tenant_id`, `document_id`, `content`, `keywords`, `chunk_index`, `created_at`, `updated_at`)
                         VALUES (?, ?, ?, ?, ?, NOW(), NOW())',
                        [$tid, $id, $chunkText, $kw, $idx]
                    );
                }

                $pdo->commit();
                \Activity::log(\Activity::SETTINGS_UPDATE, $me, $tid, 'Saved knowledge #' . $id);
                call_user_func(['\\Auth', 'flash'], 'success', 'Business knowledge saved and indexed (' . count($chunks) . ' sections).');
            } catch (\Throwable $e) {
                $pdo->rollBack();
                \Util::log('knowledge save failed: ' . $e->getMessage(), 'error.log');
                call_user_func(['\\Auth', 'flash'], 'danger', 'Failed to save knowledge document.');
            }
        } elseif ($action === 'delete') {
            $id = (int) $request->input('id', 0);
            \Db::exec('UPDATE `knowledge_documents` SET `deleted_at` = NOW(), `is_active` = 0 WHERE `id` = ? AND `tenant_id` = ?', [$id, $tid]);
            \Db::exec('DELETE FROM `knowledge_chunks` WHERE `document_id` = ? AND `tenant_id` = ?', [$id, $tid]);
            \Activity::log(\Activity::SETTINGS_UPDATE, $me, $tid, 'Deleted knowledge #' . $id);
            call_user_func(['\\Auth', 'flash'], 'success', 'Knowledge document removed.');
        }

        return redirect()->route('admin.knowledge');
    }
}
