<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class SuggestionController extends Controller
{
    public function index(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $tid = call_user_func(['\\Auth', 'requireTenant']);

        $daysParam = (int) $request->query('days', 30);
        $days = in_array($daysParam, [7, 30, 90, 365], true) ? $daysParam : 30;

        $top = \Db::all(
            "SELECT l.`suggestion_text`, l.`faq_id`, COUNT(*) AS `clicks`, MAX(l.`created_at`) AS `last_click`
             FROM `chatbot_suggestion_logs` l
             WHERE l.`tenant_id` = ? AND l.`deleted_at` IS NULL AND l.`selected` = 1 AND l.`created_at` >= (NOW() - INTERVAL $days DAY)
             GROUP BY l.`suggestion_text`, l.`faq_id` ORDER BY `clicks` DESC, `last_click` DESC LIMIT 50",
            [$tid]
        );

        $totalClicks = (int) \Db::val(
            "SELECT COUNT(*) FROM `chatbot_suggestion_logs` WHERE `tenant_id` = ? AND `deleted_at` IS NULL AND `selected` = 1 AND `created_at` >= (NOW() - INTERVAL $days DAY)",
            [$tid]
        );

        $max = $top === [] ? 1 : max(1, (int) $top[0]['clicks']);
        $periods = [
            7 => 'Last 7 days',
            30 => 'Last 30 days',
            90 => 'Last 90 days',
            365 => 'Last year',
        ];

        return view('admin.suggestions', compact(
            'days',
            'top',
            'totalClicks',
            'max',
            'periods'
        ));
    }
}
