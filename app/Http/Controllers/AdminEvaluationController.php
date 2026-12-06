<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Administration : évaluateurs agréés, missions sur place, évaluations (retrait pour fraude), demandes d'accompagnement. */
class AdminEvaluationController extends Controller
{
    public function evaluators(): View
    {
        return view('admin.evaluateurs', [
            'rows' => DB::table('evaluators')->orderByDesc('active')->orderBy('name')->get(),
            'counts' => DB::table('evaluations')->whereNotNull('evaluator_id')->selectRaw('evaluator_id, COUNT(*) as n')->groupBy('evaluator_id')->pluck('n', 'evaluator_id'),
        ]);
    }

    public function addEvaluator(Request $request): RedirectResponse
    {
        $d = $request->validate(['account' => ['required', 'string', 'max:160'], 'title' => ['nullable', 'string', 'max:160'], 'country' => ['nullable', 'string', 'max:60']]);
        $acc = trim($d['account']);
        $digits = preg_replace('/\D/', '', $acc);
        $a = DB::table('accounts')->where('email', strtolower($acc))
            ->when(strlen($digits) >= 8, fn ($q) => $q->orWhere('phone', 'like', '%'.substr($digits, -8)))->first();
        if (! $a) {
            return back()->withErrors(['account' => 'Aucun compte membre avec cet e-mail ou ce téléphone. La personne doit d’abord créer un compte.']);
        }
        DB::table('evaluators')->updateOrInsert(['user_key' => $a->id], [
            'name' => $a->name, 'title' => $d['title'] ?? null, 'country' => $d['country'] ?? null, 'active' => true, 'updated_at' => now(), 'created_at' => now(),
        ]);

        return back()->with('saved', $a->name.' est maintenant évaluateur agréé.');
    }

    public function toggleEvaluator(int $id): RedirectResponse
    {
        $r = DB::table('evaluators')->where('id', $id)->first();
        abort_unless($r, 404);
        DB::table('evaluators')->where('id', $id)->update(['active' => ! $r->active, 'updated_at' => now()]);

        return back()->with('saved', $r->active ? 'Agrément retiré.' : 'Agrément rétabli.');
    }

    public function missions(): View
    {
        return view('admin.missions', [
            'rows' => DB::table('evaluation_missions')->orderByDesc('id')->limit(300)->get(),
            'evaluators' => DB::table('evaluators')->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function updateMission(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate([
            'status' => ['required', 'in:demande,devis,confirmee,realisee,annulee'], 'quote' => ['nullable', 'integer', 'min:0'],
            'evaluators' => ['nullable', 'array'], 'evaluators.*' => ['integer'], 'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        DB::table('evaluation_missions')->where('id', $id)->update([
            'status' => $d['status'], 'quote' => $d['quote'] ?? null, 'evaluator_ids' => implode(',', $d['evaluators'] ?? []) ?: null,
            'admin_notes' => $d['admin_notes'] ?? null, 'updated_at' => now(),
        ]);

        return back()->with('saved', 'Mission mise à jour.');
    }

    public function evaluations(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        return view('admin.evaluations', [
            'q' => $q,
            'rows' => DB::table('evaluations')->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('code', strtoupper($q))->orWhereRaw('LOWER(subject_name) LIKE ?', ['%'.mb_strtolower($q).'%'])))
                ->orderByDesc('id')->limit(200)->get(),
            'support' => DB::table('support_requests')->orderByDesc('id')->limit(100)->get(),
        ]);
    }

    /** Retrait public pour fraude prouvée (avec motif affiché sur le rapport). */
    public function withdraw(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300'], 'action' => ['required', 'in:retirer,retablir']]);
        DB::table('evaluations')->where('id', $id)->update($d['action'] === 'retirer'
            ? ['status' => 'retiree', 'withdrawn_reason' => $d['reason'], 'updated_at' => now()]
            : ['status' => 'active', 'withdrawn_reason' => null, 'updated_at' => now()]);

        return back()->with('saved', $d['action'] === 'retirer' ? 'Évaluation retirée.' : 'Évaluation rétablie.');
    }

    public function supportStatus(Request $request, int $id): RedirectResponse
    {
        $s = $request->validate(['status' => ['required', 'in:nouvelle,contactee,en_cours,terminee']])['status'];
        DB::table('support_requests')->where('id', $id)->update(['status' => $s, 'updated_at' => now()]);

        return back()->with('saved', 'Demande d’accompagnement mise à jour.');
    }
}
