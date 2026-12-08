<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\Request;

/**
 * Reviewing and merging guests who were entered more than once.
 *
 * Every merge is confirmed by a person. Two people can legitimately share an
 * office phone number, so nothing here happens automatically.
 */
class DuplicateController extends Controller
{
    public function index()
    {
        return view('duplicates.index', [
            'groups' => Client::duplicateGroups(),
        ]);
    }

    /** 
     * Fold the chosen duplicates into the record being kept.
     */
    public function merge(Request $req)
    {
        $data = $req->validate([
            'keep_id'      => 'required|exists:clients,id',
            'merge_ids'    => 'required|array|min:1',
            'merge_ids.*'  => 'exists:clients,id',
        ]);

        $keeper = Client::findOrFail($data['keep_id']);

        // Guard against a record being merged into itself.
        $duplicates = Client::whereIn('id', $data['merge_ids'])
            ->where('id', '!=', $keeper->id)
            ->get();

        if ($duplicates->isEmpty()) {
            return back()->with('error', 'Nothing to merge — pick at least one other record.');
        }

        $visitsMoved = 0;
        foreach ($duplicates as $duplicate) {
            $visitsMoved += $keeper->absorb($duplicate);
        }

        return redirect()->route('admin.duplicates.index')->with(
            'success',
            sprintf(
                '%d record%s merged into %s. %d visit%s moved. The merged record%s %s in the Recycle Bin.',
                $duplicates->count(), $duplicates->count() === 1 ? '' : 's',
                $keeper->name,
                $visitsMoved, $visitsMoved === 1 ? '' : 's',
                $duplicates->count() === 1 ? '' : 's',
                $duplicates->count() === 1 ? 'is' : 'are'
            )
        );
    }
}
