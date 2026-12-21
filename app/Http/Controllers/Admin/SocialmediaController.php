<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Socialmedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin > Social Media (module 14): the social links of the site footer, all edited on one page.
 * AuthorizeAdminModule checks access to the module. Saving clears the cached footer (FlushSiteLayoutCache).
 */
class SocialmediaController extends Controller
{
    public function index()
    {
        $socialmedias = Socialmedia::orderBy('display_order')->orderBy('id')->get(['id', 'name', 'sociallink', 'status', 'display_order']);

        return view('admin.socialmedia.index', compact('socialmedias'));
    }

    /** Saves the rows (fields status_{id}, sociallink_{id}, display_order_{id}); only the changed ones are written. */
    public function store(Request $request)
    {
        $socialmedias = Socialmedia::get(['id', 'name', 'sociallink', 'status', 'display_order']);

        $rules = $messages = $attributes = [];
        foreach ($socialmedias as $row) {
            $request->merge([
                "sociallink_{$row->id}" => trim((string) $request->input("sociallink_{$row->id}")),
                "display_order_{$row->id}" => trim((string) $request->input("display_order_{$row->id}")),
            ]);
            // A link shown in the footer needs an address
            $rules["sociallink_{$row->id}"] = ['nullable', 'string', 'max:255', 'url:http,https', "required_with:status_{$row->id}"];
            $rules["display_order_{$row->id}"] = ['nullable', 'integer', 'min:0', 'max:99999'];
            $messages["sociallink_{$row->id}.required_with"] = "Enter the {$row->name} link, or untick it.";
            $messages["sociallink_{$row->id}.url"] = "The {$row->name} link must be a full address starting with https://.";
            $attributes["sociallink_{$row->id}"] = "{$row->name} link";
            $attributes["display_order_{$row->id}"] = "{$row->name} display order";
        }
        $request->validate($rules, $messages, $attributes);

        $changes = [];
        foreach ($socialmedias as $row) {
            $fields = [
                'status' => $request->boolean("status_{$row->id}") ? 1 : 0,
                'sociallink' => (string) $request->input("sociallink_{$row->id}"),
                'display_order' => (int) $request->input("display_order_{$row->id}"),
            ];
            if ($fields !== ['status' => (int) $row->status, 'sociallink' => (string) $row->sociallink, 'display_order' => (int) $row->display_order]) {
                $changes[$row->id] = $fields + ['updated_at' => now()];
            }
        }

        DB::transaction(function () use ($changes) {
            foreach ($changes as $id => $fields) {
                Socialmedia::whereKey($id)->update($fields);
            }
        });

        return redirect('/admin/socialmedia')->with('success', 'Social Link Successfully Updated!');
    }
}
