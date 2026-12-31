<?php

namespace App\Services\Investigacao;

use App\Models\Investigacao;
use App\Support\Documento;
use App\Support\TrilhaConta;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CadastroPessoaEstudio
{
    public function __construct(private AcervoInvestigativo $acervo, private DesfazerAlvo $desfazer) {}

    public static function documento(string $valor): string
    {
        $doc = strtoupper(preg_replace('/[.\/\s-]/', '', $valor));
        if (! Documento::valido($doc) || Documento::normalizar($doc) !== $doc) {
            throw ValidationException::withMessages(['documento' => 'Confira o CPF ou CNPJ completo.']);
        }

        return $doc;
    }

    public function cadastrar(int $conta, string $documento, ?string $nome = null, ?int $casoId = null): array
    {
        $doc = self::documento($documento);

        return $this->gravar($conta, [$doc], $casoId, $this->acervo->nomeInformado($doc, $nome))[$doc];
    }

    /** @param list<string> $documentos */
    public function lote(int $conta, array $documentos, ?int $casoId): array
    {
        return $this->gravar($conta, array_unique(array_map(self::documento(...), $documentos)), $casoId);
    }

    /** @return array<string, int> */
    public function existentes(int $conta, array $documentos): array
    {
        return DB::table('pessoas')->where('user_id', $conta)->whereIn('documento', $documentos)
            ->pluck('id', 'documento')->all();
    }

    /** Uma só transação, inclusive para os vínculos. O nome só é informado no cadastro avulso. */
    private function gravar(int $conta, array $documentos, ?int $casoId, ?string $nome = null): array
    {
        return DB::transaction(function () use ($conta, $documentos, $casoId, $nome) {
            $caso = $casoId === null ? null : Investigacao::where('user_id', $conta)->lockForUpdate()->findOrFail($casoId);
            if (! $documentos) {
                return [];
            }

            // Mesma trava do cadastro original. Ordem global inclusive para lotes em ordem inversa.
            $chaves = array_map(fn ($doc) => "estudio:$conta:pessoa:$doc", $documentos);
            DB::select('select pg_advisory_xact_lock(trava) from (
                select distinct hashtext(value) as trava from jsonb_array_elements_text(?::jsonb) order by trava
            ) as travas', [json_encode(array_values($chaves), JSON_THROW_ON_ERROR)]);

            $ids = DB::table('pessoas')->where('user_id', $conta)->whereIn('documento', $documentos)
                ->orderBy('documento')->lockForUpdate()->pluck('id', 'documento')->all();
            $faltam = array_values(array_diff($documentos, array_keys($ids)));
            $criadas = $origens = [];
            if ($faltam) {
                // A sincronização do acervo também insere fichas. Só RETURNING comprova autoria.
                $novas = DB::select('insert into pessoas (user_id, documento, nome)
                    select ?, value, ? from jsonb_array_elements_text(?::jsonb) order by value
                    on conflict (user_id, documento) do nothing returning id, documento, created_at',
                    [$conta, $nome, json_encode($faltam, JSON_THROW_ON_ERROR)]);
                foreach ($novas as $pessoa) {
                    $doc = $pessoa->documento;
                    $ids[$doc] = $pessoa->id;
                    $criadas[$doc] = $this->desfazer->emitir($conta, $pessoa, $casoId);
                    $origens[] = $this->acervo->origem($conta, $pessoa->id, 'manual', 'cadastro', 'Cadastro manual',
                        Documento::ehCpf($doc) ? 'Pessoa física' : 'Pessoa jurídica', null, null);
                }
                if (count($novas) !== count($faltam)) {
                    $ids += $this->existentes($conta, $faltam);
                }
                DB::table('pessoa_origens')->insertOrIgnore($origens);
            }

            if ($caso) {
                $this->vincular($caso, $ids);
            }
            $fichas = [];
            foreach ($documentos as $doc) {
                $fichas[$doc] = ['id' => $ids[$doc], 'criada' => isset($criadas[$doc])];
                if (isset($criadas[$doc])) {
                    $fichas[$doc]['desfazer'] = $criadas[$doc];
                }
            }

            return $fichas;
        });
    }

    public function adicionar(int $conta, int $casoId, int $pessoaId): void
    {
        DB::transaction(function () use ($conta, $casoId, $pessoaId) {
            $caso = Investigacao::where('user_id', $conta)->lockForUpdate()->findOrFail($casoId);
            $pessoa = DB::table('pessoas')->where(['user_id' => $conta, 'id' => $pessoaId])->lockForUpdate()->firstOrFail();
            $this->vincular($caso, [self::documento($pessoa->documento) => $pessoa->id]);
        });
    }

    /** A inclusão no caderno não constitui evidência de uma relação no grafo. */
    private function vincular(Investigacao $caso, array $ids): void
    {
        $conta = $caso->user_id;
        $vinculos = DB::select('insert into investigacao_pessoa (user_id, investigacao_id, pessoa_id)
            select ?, ?, value::bigint from jsonb_array_elements_text(?::jsonb)
            on conflict do nothing returning pessoa_id',
            [$conta, $caso->id, json_encode(array_values($ids), JSON_THROW_ON_ERROR)]);
        if ($vinculos) {
            $origens = array_map(fn ($v) => $this->acervo->origem($conta, $v->pessoa_id, 'caso',
                (string) $caso->id, 'Caderno', 'Incluída manualmente', $caso->id, null), $vinculos);
            DB::table('pessoa_origens')->insertOrIgnore($origens);
            TrilhaConta::registrarCasoEmLote($conta, $caso->id, TrilhaConta::CASO_PESSOA_ENTROU, array_map(
                fn ($vinculo) => ['pessoa_id' => $vinculo->pessoa_id, 'papel' => 'Incluída Manualmente'],
                $vinculos,
            ));
            $caso->touch();
        }
    }
}
