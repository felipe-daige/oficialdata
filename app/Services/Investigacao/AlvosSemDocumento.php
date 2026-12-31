<?php

namespace App\Services\Investigacao;

use App\Models\Investigacao;
use App\Services\Rfb\NomeCanonico;
use App\Support\Investigacao\ReconhecerAlvo;
use App\Support\Uf;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AlvosSemDocumento
{
    private const MOTIVOS = ['Cobrança de Dívida', 'Localizar Parte de Processo', 'Análise de Risco', 'Outro'];

    private const CANONICO = "upper(unaccent(regexp_replace(trim(%s), '\s+', ' ', 'g'))) = upper(unaccent(?))";

    public function __construct(private DesfazerAlvo $desfazer, private DonosDosAlvos $donos,
        private CadastroPessoaEstudio $cadastro, private AcervoInvestigativo $acervo) {}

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
            // O nome não identifica ninguém: sem `outra`, vale a ficha sem CPF que já existe com ele.
            $anterior = null;
            if ($dados['tipo'] === 'nome') {
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ["estudio:$conta:nome"]);
                $anterior = ($dados['outra'] ?? false) ? null : self::semCpf($conta)->whereRaw(sprintf(self::CANONICO, 'a.valor'), [$chave['valor']])
                    ->orderByDesc('a.id')->value('a.id');
            }
            $criado = $anterior ? 0 : DB::table('alvos')->insertOrIgnore($chave + [
                'apelido' => $dados['apelido'] ?? null,
                'finalidade' => $this->finalidade($caso, $dados['finalidade'] ?? null),
                'investigacao_id' => $caso?->id,
            ]);
            $alvo = DB::table('alvos')->where($anterior ? ['id' => $anterior] : $chave)->latest('id')->lockForUpdate()->firstOrFail();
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

    /** Nome sem CPF é ficha incompleta. Com o CPF confirmado, a linha guarda só o motivo e aponta para a pessoa. */
    private static function semCpf(int $conta): Builder
    {
        return self::consulta($conta)->where('a.tipo', 'nome')->whereNull('a.pessoa_id');
    }

    /** A ficha só com o nome, com o motivo que a busca de CPF reaproveita. */
    public function ficha(int $conta, int $id): array
    {
        return (array) self::consulta($conta)->where(['a.id' => $id, 'a.tipo' => 'nome'])->addSelect('a.finalidade')->firstOrFail();
    }

    /** As fichas sem CPF entram junto das outras em Pessoas, na primeira página. */
    public static function fichasSemCpf(int $conta, string $busca = ''): array
    {
        $busca = mb_substr(trim($busca), 0, 100);

        return self::semCpf($conta)->addSelect('a.created_at as ultima')
            ->when($busca !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereRaw('unaccent(a.valor) ilike unaccent(?)', ["%$busca%"])->orWhere('i.nome', 'ilike', "%$busca%")))
            ->orderByDesc('a.id')->get()->all();
    }

    /** Fichas da conta com o mesmo nome, com e sem CPF. Só avisa: pode ser a mesma pessoa ou um homônimo. */
    public static function mesmoNome(int $conta, string $nome): array
    {
        $semCpf = self::semCpf($conta)->whereRaw(sprintf(self::CANONICO, 'a.valor'), [$nome])->orderByDesc('a.id')->limit(5)->get()
            ->map(fn ($a) => ['alvo' => $a->id, 'nome' => $a->valor, 'documento' => null, 'caso_nome' => $a->caso_nome]);
        $pessoas = DB::table('pessoas')->where('user_id', $conta)->whereRaw('length(documento) = 11')
            ->whereRaw(sprintf(self::CANONICO, 'nome'), [$nome])->orderByDesc('id')->limit(5)->get(['id', 'nome', 'documento'])
            ->map(fn ($p) => (array) $p);

        return $pessoas->concat($semCpf)->take(5)->values()->all();
    }

    /**
     * O CPF chegou: a ficha só com o nome vira a ficha da pessoa, no mesmo caso. Se o CPF já tem ficha,
     * as duas viram uma. O caso que nasceu do nome passa a ter o documento como investigado.
     */
    public function confirmarCpf(int $conta, int $id, string $cpf, ?string $nome = null): array
    {
        return DB::transaction(function () use ($conta, $id, $cpf, $nome) {
            $linha = DB::table('alvos')->where(['user_id' => $conta, 'id' => $id, 'tipo' => 'nome']);
            // Mesma ordem das outras gravações: primeiro o caso, depois o alvo.
            $caso = $this->caso($conta, $linha->firstOrFail()->investigacao_id);
            $alvo = $linha->lockForUpdate()->firstOrFail();
            abort_if($alvo->pessoa_id !== null || $alvo->investigacao_id !== $caso?->id, 409, 'Esta ficha mudou em outra janela. Abra de novo.');

            $ficha = $this->cadastro->cadastrar($conta, $cpf, $nome ?: $alvo->valor, $caso?->id);
            $linha->update(['pessoa_id' => $ficha['id']]);
            if ($caso?->alvo_tipo === Investigacao::ALVO_NOME
                && NomeCanonico::normalizar((string) $caso->alvo_nome) === NomeCanonico::normalizar($alvo->valor)) {
                $caso->forceFill(['alvo_tipo' => Investigacao::ALVO_DOCUMENTO, 'alvo_documento' => $cpf, 'alvo_nome_canonico' => null])->save();
                $this->acervo->ligarAlvo($caso, $nome ?: $alvo->valor);
            }

            return ['id' => $ficha['id'], 'criada' => $ficha['criada'], 'documento' => $cpf, 'caso_id' => $caso?->id,
                'nome' => DB::table('pessoas')->where('id', $ficha['id'])->value('nome') ?: $alvo->valor];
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

    /** Em Pessoas (`semDono`), o nome aparece como ficha e, sem busca, só entra o que ainda não tem dono. */
    public static function listar(int $conta, ?int $caso = null, string $busca = '', ?int $antes = null, bool $semDono = false): array
    {
        $limite = 40;
        $busca = mb_substr(trim($busca), 0, 100);
        $itens = self::consulta($conta)
            ->when($caso, fn ($q) => $q->where('a.investigacao_id', $caso))
            ->where(fn ($q) => $q->where('a.tipo', '<>', 'nome')->when(! $semDono, fn ($q) => $q->orWhereNull('a.pessoa_id')))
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
