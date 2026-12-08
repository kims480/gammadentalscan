<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use Illuminate\Http\Request;

/** Admin > Settings: how the dashboard behaves for everyone. */
class AppSettingsController extends Controller
{
    public function __construct()
    {
        // every signed-in user reads them, only the owners change them
        $this->middleware('role:SUPER_ADMIN|DEVELOPER', ['only' => ['update']]);
    }

    public function show()
    {
        return response()->json(['success' => true, 'page_tabs' => AppSetting::read('page_tabs', '0') === '1']);
    }

    public function update(Request $request)
    {
        $data = $request->validate(['page_tabs' => 'required|boolean']);
        AppSetting::write('page_tabs', $data['page_tabs'] ? '1' : '0');
        return $this->show();
    }
}
