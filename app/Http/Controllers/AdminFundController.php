<?php

namespace App\Http\Controllers;

use App\Support\Media;
use App\Terrain\Growth\Funding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Administration des collectes : projets (création après vérification), nouvelles du chantier, dons, propositions. */
class AdminFundController extends Controller
{
    public function index(): View
    {
        $rows = DB::table('fund_projects')->orderByDesc('id')->get()->map(function ($p) {
            $p->raised = Funding::raised($p->id);
            $p->spent = Funding::spent($p->id);
            $p->donors = Funding::donors($p->id);

            return $p;
        });

        return view('admin.collectes', [
            'rows' => $rows,
            'proposals' => DB::table('fund_proposals')->orderByDesc('id')->limit(100)->get(),
            'donations' => DB::table('fund_donations')->orderByDesc('id')->limit(100)->get(),
            'titles' => DB::table('fund_projects')->pluck('title', 'id'),
        ]);
    }

    public function edit(?int $id = null): View
    {
        $p = $id ? DB::table('fund_projects')->where('id', $id)->first() : null;
        abort_if($id && ! $p, 404);

        return view('admin.collecte-edit', ['p' => $p, 'updates' => $p ? DB::table('fund_updates')->where('project_id', $p->id)->orderByDesc('id')->get() : collect()]);
    }

    public function save(Request $request, ?int $id = null): RedirectResponse
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'kind' => ['required', 'in:'.implode(',', array_keys(Funding::KINDS))],
            'country' => ['required', 'string', 'max:60'], 'city' => ['required', 'string', 'max:100'], 'partner' => ['nullable', 'string', 'max:160'],
            'summary' => ['required', 'string', 'max:300'], 'description' => ['required', 'string', 'max:20000'],
            'budget' => ['nullable', 'string', 'max:5000'], 'goal' => ['required', 'integer', 'min:1000'], 'currency' => ['required', 'in:GNF,XOF'],
            'beneficiaries' => ['nullable', 'integer', 'min:1'], 'verified_note' => ['nullable', 'string', 'max:300'],
            'status' => ['required', 'in:'.implode(',', array_keys(Funding::STATUSES))], 'deadline' => ['nullable', 'date'],
            'cover' => ['nullable', 'file', 'max:6144', 'mimetypes:image/jpeg,image/png,image/webp'],
        ]);
        // Budget : une ligne par poste, « poste | montant »
        $budget = [];
        foreach (preg_split('/\r?\n/', (string) ($d['budget'] ?? '')) as $line) {
            if (str_contains($line, '|')) {
                [$label, $amount] = array_map('trim', explode('|', $line, 2));
                $amount = (int) preg_replace('/\D/', '', $amount);
                if ($label !== '' && $amount > 0) {
                    $budget[] = [Str::limit($label, 120, ''), $amount];
                }
            }
        }
        if ($d['status'] === 'collecte' && trim((string) ($d['verified_note'] ?? '')) === '') {
            return back()->withInput()->withErrors(['verified_note' => 'Indiquez ce que l’équipe a vérifié avant d’ouvrir la collecte (visite, documents, devis…).']);
        }
        $row = collect($d)->except(['cover', 'budget'])->all() + ['budget' => json_encode($budget), 'updated_at' => now()];
        if ($file = $request->file('cover')) {
            $name = Str::uuid().'.'.($file->guessExtension() ?: 'jpg');
            $file->move(public_path('uploads/collectes'), $name);
            Media::push('uploads/collectes/'.$name);
            $row['cover'] = 'uploads/collectes/'.$name;
        }
        if ($id) {
            DB::table('fund_projects')->where('id', $id)->update($row);
        } else {
            $base = Str::slug($d['title']) ?: 'projet';
            $slug = $base;
            for ($i = 2; DB::table('fund_projects')->where('slug', $slug)->exists(); $i++) {
                $slug = $base.'-'.$i;
            }
            $id = DB::table('fund_projects')->insertGetId($row + ['slug' => $slug, 'created_at' => now()]);
        }

        return redirect()->route('admin.funding.edit', $id)->with('saved', 'Projet enregistré.');
    }

    public function addUpdate(Request $request, int $id): RedirectResponse
    {
        abort_unless(DB::table('fund_projects')->where('id', $id)->exists(), 404);
        $d = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'body' => ['required', 'string', 'max:5000'], 'spent' => ['nullable', 'integer', 'min:0'],
            'image' => ['nullable', 'file', 'max:6144', 'mimetypes:image/jpeg,image/png,image/webp'],
        ]);
        $img = null;
        if ($file = $request->file('image')) {
            $name = Str::uuid().'.'.($file->guessExtension() ?: 'jpg');
            $file->move(public_path('uploads/collectes'), $name);
            Media::push('uploads/collectes/'.$name);
            $img = 'uploads/collectes/'.$name;
        }
        DB::table('fund_updates')->insert(['project_id' => $id, 'title' => $d['title'], 'body' => $d['body'], 'spent' => $d['spent'] ?? null, 'image' => $img, 'created_at' => now(), 'updated_at' => now()]);
        // Prévenir les donateurs
        $p = DB::table('fund_projects')->where('id', $id)->first();
        $keys = DB::table('fund_donations')->where('project_id', $id)->where('status', 'accepted')->whereNotNull('donor_key')->distinct()->pluck('donor_key');
        app(\App\Terrain\Growth\Notifier::class)->sendMany($keys, 'system', 'Nouvelles du projet « '.$p->title.' »', $d['title'], route('funding.show', $p->slug));

        return back()->with('saved', 'Nouvelle publiée et donateurs prévenus.');
    }

    public function proposalStatus(Request $request, int $id): RedirectResponse
    {
        $s = $request->validate(['status' => ['required', 'in:nouvelle,etude,retenue,refusee']])['status'];
        DB::table('fund_proposals')->where('id', $id)->update(['status' => $s, 'updated_at' => now()]);

        return back()->with('saved', 'Proposition mise à jour.');
    }
}
