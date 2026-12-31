<?php

namespace App\Services\Investigacao;

use App\Models\Investigacao;
use App\Support\Investigacao\ReconhecerAlvo;
use App\Support\Uf;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AlvosSemDocumento
{
    private const MOTIVOS = ['Cobrança de Dívida', 'Localizar Parte de Processo', 'Análise de Risco', 'Outro'];

    public function __construct(private DesfazerAlvo $desfazer, private DonosDosAlvos $donos) {}

    private function normalizar(string $tipo, string|array $valor): string
    {
        if ($tipo === 'imovel') {
            if (! Uf::valida($valor['uf'])) {
                throw ValidationException::withMessages(['valor.uf' => 'Escolha um estado.']);
            }

            // A matrícula só identifica o imóvel dentro do respectivo registro.
            return json_encode([
                'uf' => Uf::normalizar($valor['uf']),
                'municipio' => preg_replace('/\s+/u', ' ', trim($valor['municipio'])),
                'cartorio' => (string) $valor['cartorio'],
                'valor' => trim($valor['valor']),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        $item = ReconhecerAlvo::reconhecer($valor);
        if (isset($item['ambiguo'])) {
            $item = array_column($item['candidatos'], null, 'tipo')[$tipo] ?? [];
        }
        if (($item['tipo'] ?? null) !== $tipo) {
            throw ValidationException::withMessages(['valor' => $item['erro'] ?? 'O tipo escolhido não corresponde ao valor.']);
        }

        return $item['valor'];
    }

    private function caso(int $conta, ?int $id): ?Investigacao
    {
        return $id === null ? null : Investigacao::where('user_id', $conta)->lockForUpdate()->findOrFail($id);
    }

    private function finalidade(?Investigacao $caso, ?string $motivo): string
    {
        $doCaso = trim((string) $caso?->finalidade_lgpd);
        if ($doCaso !== '') {
            return $doCaso;
        }
        // Os quatro motivos curtos das gavetas antigas continuam valendo. O texto livre segue o
        // mínimo do campo canônico de motivo, o mesmo das buscas sensíveis.
        $motivo = trim((string) $motivo);
        if (! in_array($motivo, self::MOTIVOS, true)
            && mb_strlen($motivo) < (int) config('advocacia.sensivel.finalidade_min', 10)) {
            throw ValidationException::withMessages(['finalidade' => $caso
                ? 'Este caso ainda não tem motivo. Escolha o motivo do alvo.'
                : 'Escolha o motivo para adicionar o alvo.']);
        }

        return mb_substr($motivo, 0, 2000);
    }

    public function guardar(int $conta, array $dados): array
    {
        $tipo = $dados['tipo'];
        $valor = $this->normalizar($tipo, $dados['valor']);
        $chave = ['user_id' => $conta, 'tipo' => $tipo, 'valor' => $valor];

        return DB::transaction(function () use ($conta, $dados, $chave) {
            $caso = $this->caso($conta, $dados['caso_id'] ?? null);
            $criado = DB::table('alvos')->insertOrIgnore($chave + [
                'apelido' => $dados['apelido'] ?? null,
                'finalidade' => $this->finalidade($caso, $dados['finalidade'] ?? null),
                'investigacao_id' => $caso?->id,
            ]);
            $alvo = DB::table('alvos')->where($chave)->lockForUpdate()->firstOrFail();
            $resposta = ['criado' => (bool) $criado];
            if ($criado) {
                $caso?->touch();
                $this->donos->aoGuardar($conta, $alvo);
                $resposta['desfazer'] = $this->desfazer->emitir($conta, $alvo, $caso?->id);
            }

            return $resposta + $this->obter($conta, $alvo->id);
        });
    }

    public function ligar(int $conta, int $id, ?int $casoId): array
    {
        return DB::transaction(function () use ($conta, $id, $casoId) {
            $caso = $this->caso($conta, $casoId);
            $linha = DB::table('alvos')->where(['user_id' => $conta, 'id' => $id]);
            $alvo = $linha->lockForUpdate()->firstOrFail();
            if ($alvo->investigacao_id !== $casoId) {
                $linha->update([
                    'investigacao_id' => $casoId,
                    'finalidade' => trim((string) $caso?->finalidade_lgpd) ?: $alvo->finalidade,
                ]);
                $caso?->touch();
            }

            return $this->obter($conta, $id);
        });
    }

    private static function consulta(int $conta): Builder
    {
        return DB::table('alvos as a')->where('a.user_id', $conta)
            ->leftJoin('investigacoes as i', fn ($j) => $j->on('i.id', 'a.investigacao_id')->on('i.user_id', 'a.user_id'))
            ->leftJoin('pessoas as p', fn ($j) => $j->on('p.id', 'a.pessoa_id')->on('p.user_id', 'a.user_id'))
            ->select(['a.id', 'a.tipo', 'a.valor', 'a.apelido', 'a.pessoa_id', 'p.nome as dono',
                'a.investigacao_id as caso_id', 'i.nome as caso_nome']);
    }

    private static function apresentar(object $alvo): array
    {
        if ($alvo->tipo === 'imovel') {
            $alvo->valor = json_decode($alvo->valor, true, flags: JSON_THROW_ON_ERROR);
        }

        return (array) $alvo;
    }

    private function obter(int $conta, int $id): array
    {
        return self::apresentar(self::consulta($conta)->where('a.id', $id)->firstOrFail());
    }

    /** Em Pessoas, sem busca, só o que ainda não tem dono: o resto já está na ficha da pessoa. */
    public static function listar(int $conta, ?int $caso = null, string $busca = '', ?int $antes = null, bool $semDono = false): array
    {
        $limite = 40;
        $busca = mb_substr(trim($busca), 0, 100);
        $itens = self::consulta($conta)
            ->when($caso, fn ($q) => $q->where('a.investigacao_id', $caso))
            ->when($semDono && $busca === '', fn ($q) => $q->whereNull('a.pessoa_id'))
            ->when($antes, fn ($q) => $q->where('a.id', '<', $antes))
            ->when($busca !== '', function ($q) use ($busca) {
                $chave = preg_replace('/[\s()+.-]/', '', $busca);
                $q->where(function ($q) use ($busca, $chave) {
                    foreach (['a.valor', 'a.apelido', 'i.nome', 'p.nome'] as $campo) {
                        $q->orWhere($campo, 'ilike', "%$busca%");
                    }
                    if ($chave !== '' && $chave !== $busca) {
                        $q->orWhere('a.valor', 'ilike', "%$chave%");
                    }
                });
            })->orderByDesc('a.id')->limit($limite + 1)->get();

        return ['itens' => $itens->take($limite)->map(self::apresentar(...)), 'mais' => $itens->count() > $limite];
    }
}
