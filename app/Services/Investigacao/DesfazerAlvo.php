<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaLote;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;

final class DesfazerAlvo
{
    private const SEGUNDOS = 15 * 60;

    /** Assinado só para linhas recém-inseridas. O relógio da aplicação define o prazo. */
    public function emitir(int $conta, object $pessoa): string
    {
        return $this->assinar($conta, $pessoa, now()->timestamp + self::SEGUNDOS);
    }

    private function assinar(int $conta, object $pessoa, int $ate): string
    {
        $dados = "estudio:desfazer:$conta:$pessoa->id:$pessoa->documento:$pessoa->created_at:$ate";

        return $ate.'.'.hash_hmac('sha256', $dados, app('encrypter')->getKey());
    }

    public function executar(int $conta, int $id, string $token): void
    {
        DB::transaction(function () use ($conta, $id, $token) {
            // O bloqueio cobre também mudanças de perfil e os vínculos por FK até o DELETE.
            $ficha = DB::table('pessoas')->where(['user_id' => $conta, 'id' => $id]);
            $pessoa = $ficha->lockForUpdate()->firstOrFail();
            $ate = (int) explode('.', $token, 2)[0];
            abort_unless($ate > now()->timestamp && hash_equals($this->assinar($conta, $pessoa, $ate), $token),
                422, 'O código para desfazer não confere ou expirou. Reabra a ficha para conferir o cadastro.');

            $origens = DB::table('pessoa_origens')->where('user_id', $conta)
                ->where(fn ($q) => $q->where('pessoa_id', $id)->orWhere('partida', $id))->limit(2)->get();
            $manual = $origens->count() === 1 && $origens[0]->tipo === 'manual' && $origens[0]->referencia === 'cadastro'
                && $origens[0]->partida === null && $origens[0]->investigacao_id === null;
            $usada = ! $manual || $pessoa->perfil_revisao > 0 || $pessoa->perfil !== '{}'
                || DB::table('investigacao_pessoa')->where(['user_id' => $conta, 'pessoa_id' => $id])->exists()
                || DB::table('investigacoes')->where(['user_id' => $conta, 'alvo_documento' => $pessoa->documento])->exists()
                || $this->temConsulta($conta, $pessoa->documento);
            abort_if($usada, 409, 'A ficha já tem uso, caso ou anotação. O cadastro foi mantido.');

            // A FK remove a origem manual junto com a ficha, sem lixeira.
            $ficha->delete();
        });
    }

    /** A consulta pode já existir antes da próxima sincronização das origens do Estúdio. */
    private function temConsulta(int $conta, string $doc): bool
    {
        $cadastro = fn ($q) => $q->where($q->qualifyColumn('user_id'), $conta)
            ->whereRaw(Documento::sqlChave($q->qualifyColumn('documento')).' = ?', [$doc]);

        // A abertura do lote já pode ter vinculado o alvo sem o worker ter gravado o resultado.
        return ConsultaLote::where('user_id', $conta)
            ->where(fn ($lote) => $lote->whereHas('participantes', $cadastro)->orWhereHas('cliente', $cadastro)
                ->orWhereHas('resultados', fn ($r) => $r
                    ->whereRaw(Documento::sqlChave('alvo_documento').' = ?', [$doc])
                    ->orWhereHas('cliente', $cadastro)->orWhereHas('participante', $cadastro)
                    ->orWhereRaw(Documento::sqlChave("resultado_dados #>> '{_alvo_contexto,documento}'").' = ?', [$doc])))
            ->exists();
    }
}
