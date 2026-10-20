<?php

namespace App\Services\Consultas;

use App\Models\Cliente;
use App\Models\Participante;
use App\Services\PrivCpfDataService;
use App\Services\Rfb\NomeCanonico;
use App\Support\Documento;
use App\Support\TextoOficial;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Grava na ficha (Cliente/Participante) o nome OFICIAL que a Receita devolveu numa consulta.
 *
 * A ficha é o parâmetro das consultas seguintes: `ConsultaController` monta o alvo do lote a partir
 * de `razao_social`/`nome`. Enquanto o nome oficial só existia em memória, dentro do lote que o
 * trouxe, o lote seguinte saía de novo com o nome digitado — e a busca nominal (CEAT, antecedentes)
 * tomava `608` FATURADO pela divergência.
 *
 * 🔴 **Só nome com fé pública escreve aqui:** a razão social da RFB (bloco cadastral de topo, que
 * só o `CadastroFonte`/minhareceita produz) e o nome civil do `cadastro_pf` da Receita, conferido
 * contra o CPF do alvo. Investigativa, bot e demais bases privadas nunca tocam no nome.
 *
 * Nome digitado muito diferente do oficial costuma ser DOCUMENTO digitado errado. Trocar em
 * silêncio esconderia isso, então a troca fica registrada em `origem_ref.nome_substituido` e a
 * ficha mostra o aviso. Diferença só de grafia (caixa, acento, abreviação) troca sem aviso.
 *
 * **Completar não é trocar (2026-09-24).** Base sem fé pública (bot `/cpf3`, investigativa) pode
 * COMPLETAR um nome abreviado — "Gabriel" → "GABRIEL LUCAS BRUNHANI FAGUNDES" — porque o nome curto
 * é prefixo/abreviação do longo e a pessoa continua a mesma (`completar()`). Nome diferente nunca é
 * substituído por ela: isso continua exclusivo da Receita.
 */
class NomeOficialNaFicha
{
    /** Palavras que não identificam ninguém: conectivos de nome e sufixos societários. */
    private const IRRELEVANTES = ['DE', 'DA', 'DO', 'DAS', 'DOS', 'E', 'LTDA', 'ME', 'EPP', 'EIRELI', 'SA', 'S/A'];

    /** Base sem fé pública que só pode COMPLETAR nome: chave da fonte → campo do nome no bloco. */
    private const FONTES_QUE_COMPLETAM = ['investigativa_cpf' => 'nome'];

    public function __construct(private readonly PrivCpfDataService $identidadesPf) {}

    /**
     * @param  array<string, mixed>  $dados  `resultado_dados` (ou ficha pública) do alvo
     */
    public function aplicar(Model $alvo, array $dados): void
    {
        $documento = Documento::normalizar((string) $alvo->documento);
        $userId = (int) $alvo->user_id;

        if ($userId <= 0) {
            return;
        }

        $oficial = $this->nomeOficial($documento, $dados);

        if ($oficial !== null) {
            foreach ($this->fichasDoDocumento($userId, $documento, $alvo) as $ficha) {
                $this->gravar($ficha, $oficial, $documento);
            }

            return;
        }

        if (strlen($documento) === 11 && ($completo = $this->nomeCompletavel($dados)) !== null) {
            $this->completar($userId, $documento, $completo, $alvo);
        }
    }

    /**
     * Troca o nome da ficha (e do perfil PF) só quando o guardado é uma versão MAIS CURTA do mesmo
     * nome. Ficha vazia fica vazia e nome diferente fica como está — sem fé pública não se decide
     * quem a pessoa é, só se escreve por extenso o que já se sabia.
     */
    public function completar(int $userId, string $documento, string $nomeCompleto, ?Model $alvo = null): void
    {
        $documento = Documento::normalizar($documento);
        $nomeCompleto = trim($nomeCompleto);

        if ($userId <= 0 || $nomeCompleto === '' || ! self::completo($nomeCompleto)) {
            return;
        }

        $pf = strlen($documento) === 11;

        foreach ($this->fichasDoDocumento($userId, $documento, $alvo) as $ficha) {
            $atual = trim((string) $this->nomeAtual($ficha, $pf));

            if ($this->completa($atual, $nomeCompleto)) {
                $this->escreverNome($ficha, $nomeCompleto, $atual, $pf);
                $ficha->save();
            }
        }

        if ($pf) {
            $guardado = trim((string) ($this->identidadesPf->identidadeConhecida($documento)['nome'] ?? ''));

            if ($this->completa($guardado, $nomeCompleto)) {
                $this->identidadesPf->lembrarIdentidade($documento, ['nome' => $nomeCompleto]);
            }
        }
    }

    /** Nome e ao menos um sobrenome — conectivo não conta como sobrenome. */
    public static function completo(string $nome): bool
    {
        return count(self::palavras($nome)) >= 2;
    }

    private function completa(string $atual, string $nomeCompleto): bool
    {
        return $atual !== ''
            && self::parecido($atual, $nomeCompleto)
            && count(self::palavras($atual)) < count(self::palavras($nomeCompleto));
    }

    /** @param  array<string, mixed>  $dados */
    private function nomeCompletavel(array $dados): ?string
    {
        foreach (self::FONTES_QUE_COMPLETAM as $chaveFonte => $campo) {
            $nome = trim((string) data_get($dados, "{$chaveFonte}.{$campo}", ''));

            if ($nome !== '') {
                return $nome;
            }
        }

        return null;
    }

    /**
     * Mesmo nome escrito de outro jeito: canônico igual, ou o informado é uma abreviação do
     * oficial (cada palavra, na ordem, é igual ou inicial de uma palavra do oficial, e a primeira
     * bate). Conectivos e sufixo societário não contam.
     */
    public static function parecido(string $informado, string $oficial): bool
    {
        $a = self::palavras($informado);
        $b = self::palavras($oficial);

        if ($a === [] || $b === []) {
            return false;
        }

        if ($a === $b) {
            return true;
        }

        if ($a[0] !== $b[0]) {
            return false;
        }

        $j = 0;
        foreach ($a as $palavra) {
            $achou = false;
            while ($j < count($b)) {
                $alvo = $b[$j++];
                if ($palavra === $alvo || (strlen($palavra) === 1 && str_starts_with($alvo, $palavra))) {
                    $achou = true;
                    break;
                }
            }

            if (! $achou) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    private static function palavras(string $nome): array
    {
        $nome = (string) preg_replace('/[^A-Z0-9\/ ]/', ' ', NomeCanonico::normalizar($nome));

        return array_values(array_filter(
            explode(' ', $nome),
            fn (string $p) => $p !== '' && ! in_array($p, self::IRRELEVANTES, true),
        ));
    }

    /** @param  array<string, mixed>  $dados */
    private function nomeOficial(string $documento, array $dados): ?string
    {
        if (strlen($documento) === 14) {
            return TextoOficial::semAspasDeBorda((string) ($dados['razao_social'] ?? ''));
        }

        if (strlen($documento) !== 11 || ! is_array($dados['cadastro_pf'] ?? null)) {
            return null;
        }

        $bloco = $dados['cadastro_pf'];

        // O bloco tem de ser DESTE CPF: nome de outra pessoa na ficha é pior que nome nenhum.
        if (Documento::normalizar((string) ($bloco['cpf'] ?? '')) !== $documento) {
            return null;
        }

        $nome = trim((string) ($bloco['nome_civil'] ?? '')) ?: trim((string) ($bloco['nome'] ?? ''));

        return $nome !== '' ? $nome : null;
    }

    /** @return list<Model> */
    private function fichasDoDocumento(int $userId, string $documento, ?Model $alvo = null): array
    {
        $chave = Documento::sqlChave('documento').' = ?';

        $fichas = [
            ...Cliente::where('user_id', $userId)->whereRaw($chave, [$documento])->get()->all(),
            ...Participante::where('user_id', $userId)->whereRaw($chave, [$documento])->get()->all(),
        ];

        // A própria instância do alvo, não uma cópia: quem chamou segue usando e salvando ela.
        return array_map(
            fn (Model $ficha) => $alvo !== null && $ficha::class === $alvo::class && $ficha->getKey() === $alvo->getKey()
                ? $alvo
                : $ficha,
            $fichas,
        );
    }

    private function gravar(Model $ficha, string $oficial, string $documento): void
    {
        $pf = strlen($documento) === 11;
        $anterior = trim((string) $this->nomeAtual($ficha, $pf));

        if ($anterior === $oficial) {
            return;
        }

        $this->escreverNome($ficha, $oficial, $anterior, $pf);

        if ($anterior !== '' && ! self::parecido($anterior, $oficial)) {
            $origem = (array) ($ficha->origem_ref ?? []);
            $origem['nome_substituido'] = [
                'informado' => $anterior,
                'oficial' => $oficial,
                'em' => now()->toIso8601String(),
            ];
            $ficha->origem_ref = $origem;

            Log::info('Nome da ficha substituído pelo oficial da Receita', [
                'ficha' => class_basename($ficha),
                'id' => $ficha->getKey(),
                'informado' => $anterior,
                'oficial' => $oficial,
            ]);
        }

        $ficha->save();
    }

    /**
     * Nome escrito pelo USUÁRIO (edição da ficha). Mesmos campos da troca oficial, e o aviso de
     * troca sai: quem edita o nome viu o nome. Não salva. A próxima consulta com fé pública volta a
     * gravar o oficial — é a regra, e o aviso reaparece se ele for muito diferente.
     */
    public function definirManual(Model $ficha, string $nome): void
    {
        $nome = trim($nome);

        if ($nome === '') {
            return;
        }

        $pf = strlen(Documento::normalizar((string) $ficha->documento)) === 11;
        $this->escreverNome($ficha, $nome, trim((string) $this->nomeAtual($ficha, $pf)), $pf);

        $origem = (array) ($ficha->origem_ref ?? []);
        unset($origem['nome_substituido']);
        $ficha->origem_ref = $origem ?: null;
    }

    /** Escreve o nome nos campos certos de cada tipo de ficha. Não salva. */
    private function escreverNome(Model $ficha, string $nome, string $anterior, bool $pf): void
    {
        if ($ficha instanceof Participante) {
            $ficha->razao_social = $nome;
            // PF: as telas legadas alternam entre os dois campos (ver AtualizarNomeAlvoPf). PJ: o
            // fantasia é da RFB e fica com o AtualizarFichaCadastralService.
            if ($pf && $this->acompanha($ficha->nome_fantasia, $anterior)) {
                $ficha->nome_fantasia = $nome;
            }
        } elseif ($pf) {
            $ficha->nome = $nome;
            if (trim((string) $ficha->razao_social) !== '') {
                $ficha->razao_social = $nome;
            }
        } else {
            $ficha->razao_social = $nome;
            // `nome` do cliente PJ quase sempre repete a razão; quando é outra coisa (contato),
            // não é identidade da empresa e fica.
            if ($this->acompanha($ficha->nome, $anterior)) {
                $ficha->nome = $nome;
            }
        }
    }

    private function nomeAtual(Model $ficha, bool $pf): ?string
    {
        if ($ficha instanceof Participante) {
            return $ficha->razao_social;
        }

        return $pf
            ? ($ficha->nome ?: $ficha->razao_social)
            : ($ficha->razao_social ?: $ficha->nome);
    }

    private function acompanha(?string $campo, string $anterior): bool
    {
        $campo = trim((string) $campo);

        return $campo === '' || NomeCanonico::normalizar($campo) === NomeCanonico::normalizar($anterior);
    }
}
