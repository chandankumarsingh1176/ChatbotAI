<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');

class HomeController extends Controller
{
    public function index(Request $request)
    {
        $name = 'Chatbot';
        $key = (string) $request->query('key', '');

        try {
            $tenant = \Tenant::resolveForWidget($key !== '' ? $key : null);
            if ($tenant !== null && isset($tenant['name'])) {
                $name = (string) $tenant['name'];
            }
        } catch (\Throwable $e) {
        }

        return view('index', compact('name', 'key'));
    }


}
