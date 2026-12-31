<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaLote;
use App\Models\Investigacao;
use App\Support\Documento;
use App\Support\TrilhaConta;
use Illuminate\Support\Facades\DB;

final class DesfazerAlvo
{
    private const SEGUNDOS = 15 * 60;

    /** Assinado só para linhas recém-inseridas. O relógio da aplicação define o prazo. */
    public function emitir(int $conta, object $pessoa, ?int $casoId = null): string
    {
        return $this->assinar($conta, $pessoa, now()->timestamp + self::SEGUNDOS, $casoId);
    }

    private function assinar(int $conta, object $pessoa, int $ate, ?int $casoId): string
    {
        // Um cadastro avulso não autoriza desfazer um vínculo feito depois.
        $prazo = $casoId === null ? (string) $ate : "$ate.$casoId";
        $chave = $pessoa->documento ?? "alvo:$pessoa->tipo:$pessoa->valor";
        $dados = "estudio:desfazer:$conta:$pessoa->id:$chave:$pessoa->created_at:$prazo";

        return $prazo.'.'.hash_hmac('sha256', $dados, app('encrypter')->getKey());
    }

    private function conferir(int $conta, object $alvo, int $ate, ?int $casoId, string $token): void
    {
        abort_unless($ate > now()->timestamp && hash_equals($this->assinar($conta, $alvo, $ate, $casoId), $token),
            422, 'O código para desfazer não confere ou expirou. Confira o cadastro.');
    }

    public function semDocumento(int $conta, int $id, string $token): void
    {
        DB::transaction(function () use ($conta, $id, $token) {
            $partes = explode('.', $token, 3);
            $casoId = count($partes) === 3 ? (int) $partes[1] : null;
            $caso = $casoId === null ? null : Investigacao::where('user_id', $conta)->lockForUpdate()->find($casoId);
            $linha = DB::table('alvos')->where(['user_id' => $conta, 'id' => $id]);
            $alvo = $linha->lockForUpdate()->firstOrFail();
            $this->conferir($conta, $alvo, (int) $partes[0], $casoId, $token);
            abort_if($alvo->investigacao_id !== $casoId, 409, 'O caso mudou. O alvo foi mantido.');

            $linha->delete();
            $caso?->touch();
        });
    }

    public function executar(int $conta, int $id, string $token): void
    {
        DB::transaction(function () use ($conta, $id, $token) {
            $partes = explode('.', $token, 3);
            $ate = (int) $partes[0];
            $casoId = count($partes) === 3 ? (int) $partes[1] : null;

            // Mesma ordem do cadastro e da edição do caderno. A FK também protege novos vínculos.
            $caso = $casoId === null ? null : Investigacao::where('user_id', $conta)->lockForUpdate()->find($casoId);
            $ficha = DB::table('pessoas')->where(['user_id' => $conta, 'id' => $id]);
            $pessoa = $ficha->lockForUpdate()->firstOrFail();
            $this->conferir($conta, $pessoa, $ate, $casoId, $token);

            $vinculos = DB::table('investigacao_pessoa')->where(['user_id' => $conta, 'pessoa_id' => $id]);
            $casos = (clone $vinculos)->limit(2)->lockForUpdate()->pluck('investigacao_id')->all();
            $usada = $casos !== ($casoId === null ? [] : [$casoId])
                || DB::table('alvos')->where(['user_id' => $conta, 'pessoa_id' => $id])->exists()
                || ! $this->somenteCadastro($conta, $id, $casoId)
                // Só olhar o Histórico não é uso.
                || $pessoa->perfil_revisao > 0 || preg_grep('/^visita_/', array_keys(json_decode($pessoa->perfil, true) ?: []), PREG_GREP_INVERT)
                // Ligada a um cadastro antigo, a ficha não nasceu só deste cadastro.
                || $pessoa->cliente_id !== null || $pessoa->participante_id !== null
                || DB::table('investigacoes')->where(['user_id' => $conta, 'alvo_documento' => $pessoa->documento])->exists()
                || ($casoId !== null && (! $caso || $this->usadaNoCaso($caso, $pessoa)))
                || $this->temConsulta($conta, $pessoa->documento);
            abort_if($usada, 409, 'A ficha já tem uso, caso ou anotação. O cadastro foi mantido.');

            if ($caso) {
                $vinculos->where('investigacao_id', $caso->id)->delete();
                TrilhaConta::registrarCaso($conta, $caso->id, TrilhaConta::CASO_PESSOA_SAIU, [
                    'pessoa_id' => $id, 'papel' => 'Incluída Manualmente',
                ]);
            }
            $ficha->delete(); // As origens saem pela FK.
            $caso?->touch();
        });
    }

    private function somenteCadastro(int $conta, int $id, ?int $casoId): bool
    {
        $origens = DB::table('pessoa_origens')->where('user_id', $conta)
            ->where(fn ($q) => $q->where('pessoa_id', $id)->orWhere('partida', $id))->limit(3)->get();
        $manual = $origens->firstWhere('tipo', 'manual');
        if (! $manual || $manual->referencia !== 'cadastro' || $manual->partida !== null || $manual->investigacao_id !== null) {
            return false;
        }
        if ($origens->count() === 1) {
            return true;
        }
        $caso = $origens->firstWhere('tipo', 'caso');

        return $casoId !== null && $origens->count() === 2 && $caso && $caso->partida === null
            && $caso->investigacao_id === $casoId && $caso->referencia === (string) $casoId;
    }

    private function usadaNoCaso(Investigacao $caso, object $pessoa): bool
    {
        $chave = ['user_id' => $caso->user_id, 'investigacao_id' => $caso->id];
        $json = DB::table('investigacao_painel')->where($chave)->value('layout');
        $layout = json_decode($json ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $marcas = array_keys($layout['marcas'] ?? []);
        $nos = ['ficha_'.$pessoa->id, (Documento::ehCpf($pessoa->documento) ? 'pf_' : 'pj_').$pessoa->documento];

        // O quadro usa foco:cartão e foco:pessoa:nó. Uma evidência tem a chave e_de__para__tipo.
        foreach (array_merge(array_keys($layout['posicoes'] ?? []), $marcas) as $id) {
            if (array_intersect($nos, preg_split('/^e_|__|:/', $id))) {
                return true;
            }
        }

        // A pista é marcada pelo contato compartilhado. O Caderno guarda as duas pontas do vínculo.
        return DB::table('investigacao_relacoes')->where($chave)
            ->where(fn ($q) => $q->whereIn('de', $nos)->orWhereIn('para', $nos))
            ->where(fn ($q) => $q->where('natureza', 'manual')->orWhereIn('para', $marcas))
            ->exists();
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
