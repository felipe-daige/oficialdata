<?php

namespace App\Services\Consultas;

use App\Services\Consultas\Contracts\FonteComDiagnostico;

/**
 * Ponto ÚNICO que traduz um código de erro do provedor em diagnóstico exibível: pergunta primeiro
 * à FONTE (que pode reinterpretar o código na origem dela) e só então aplica a tabela GLOBAL.
 *
 * Motivo de existir (docs/plataforma/camada-consultas/diagnostico-por-fonte.md): a tradução era feita por uma tabela
 * global chaveada SÓ por código, então toda origem que reinterpreta um número entregava ao cliente
 * — que já pagou a consulta — uma orientação errada. Aconteceu em produção com o `620` do
 * `receita-federal/nirf`: o texto global manda "autorizar no portal do órgão", e naquela fonte não
 * existe portal nenhum, o que a origem disse foi "não tenho dados suficientes sobre este imóvel".
 *
 * Duas superfícies consomem daqui, e as duas erravam juntas:
 * - o TEXTO do card de falha (`ResultadoDetalhePresenter::erroCert()`);
 * - a OFERTA de reconsulta (`RetryConsultaService`), que decide se o botão aparece — errar aqui
 *   cobra do cliente uma repetição que falha idêntico.
 *
 * O resolver NUNCA decide ESTADO: card de falha continua `erro_integracao`, e o estado persistido
 * é decisão do `normalizar()` da fonte. Ver `FonteComDiagnostico` para a divisão completa.
 */
class DiagnosticoFonteResolver
{
    /** Eixo "de quem é o problema" da taxonomia de retry (espelha `consultas.retry.motivos`). */
    public const RESPONSAVEIS = ['origem', 'usuario', 'plataforma', 'provedor'];

    /** Faixa de códigos do contrato InfoSimples (docs/provedores/infosimples/README.md). */
    public const CODIGO_MIN = 600;

    public const CODIGO_MAX = 699;

    public function __construct(private FonteRegistry $registry) {}

    /**
     * Diagnóstico DA FONTE para este código, ou `null` quando ela não reinterpreta o código (o
     * caso de ~95% delas) — aí o chamador segue com o global.
     *
     * Override malformado é IGNORADO em produção (cai no global) em vez de renderizar um card sem
     * rótulo: o shape é responsabilidade do teste-guarda (`DiagnosticoShapeGuardTest`), que varre o
     * registry inteiro e falha no CI antes de qualquer deploy.
     *
     * @param  array<string, mixed>  $raw
     * @return array{rotulo:string,texto:string,reconsulta_util?:bool,responsavel?:string}|null
     */
    public function override(?string $chave, int $codigo, array $raw = []): ?array
    {
        if ($chave === null || $chave === '') {
            return null;
        }

        $fonte = $this->registry->get($chave);
        if (! $fonte instanceof FonteComDiagnostico) {
            return null;
        }

        $diagnostico = $fonte->diagnosticoDe($codigo, $raw);

        if ($diagnostico === null || self::problemasDeShape($codigo, $diagnostico) !== []) {
            return null;
        }

        $diagnostico['texto'] = \App\Support\MensagemPublica::neutralizar($diagnostico['texto']);

        return $diagnostico;
    }

    /**
     * Diagnóstico GLOBAL do código, ou `null` se o código não estiver na tabela (o chamador decide
     * o fallback genérico — ver `generico()`).
     *
     * @return array{rotulo:string,texto:string}|null
     */
    public function globalDe(int $codigo): ?array
    {
        $d = self::DIAGNOSTICO_CODIGO[$codigo] ?? null;

        return $d === null ? null : ['rotulo' => $d[0], 'texto' => $d[1]];
    }

    /**
     * O que o card deve dizer: override da fonte > tabela global > genérico. Sempre devolve algo.
     *
     * @param  array<string, mixed>  $raw
     * @return array{rotulo:string,texto:string,reconsulta_util?:bool,responsavel?:string}
     */
    public function paraCard(?string $chave, int $codigo, array $raw = []): array
    {
        return $this->override($chave, $codigo, $raw)
            ?? $this->globalDe($codigo)
            ?? $this->generico();
    }

    /**
     * Fallback de código não mapeado. Único lugar do produto onde "refaça a consulta" é a
     * orientação padrão — só é correta para instabilidade, por isso todo código de classe `fatal`
     * está explicitamente na tabela acima.
     *
     * @return array{rotulo:string,texto:string}
     */
    public function generico(): array
    {
        return [
            'rotulo' => 'Erro com o site de consultas do provedor',
            'texto' => 'O site de consultas oficial está instável no momento. Refaça a consulta.',
        ];
    }

    /**
     * Problemas de shape de um override, para o teste-guarda (lista vazia = válido).
     *
     * O que se checa e por quê:
     * - `rotulo`/`texto` vazios deixariam o card mudo depois de uma consulta PAGA;
     * - código fora de 600–699 é quase sempre engano de digitação (200/612 não são falha);
     * - `responsavel` fora do enum some silenciosamente da taxonomia de retry;
     * - `reconsulta_util` não-booleano vira `true` por coerção e passa a OFERECER repetição
     *   cobrada — o erro mais caro possível aqui.
     *
     * @param  array<string, mixed>  $diagnostico
     * @return array<int, string>
     */
    public static function problemasDeShape(int $codigo, array $diagnostico): array
    {
        $problemas = [];

        if ($codigo < self::CODIGO_MIN || $codigo > self::CODIGO_MAX) {
            $problemas[] = "código {$codigo} fora da faixa ".self::CODIGO_MIN.'–'.self::CODIGO_MAX;
        }

        foreach (['rotulo', 'texto'] as $campo) {
            $valor = $diagnostico[$campo] ?? null;
            if (! is_string($valor) || trim($valor) === '') {
                $problemas[] = "`{$campo}` ausente ou vazio";
            }
        }

        if (array_key_exists('responsavel', $diagnostico)
            && ! in_array($diagnostico['responsavel'], self::RESPONSAVEIS, true)) {
            $problemas[] = '`responsavel` fora do enum ('.implode('|', self::RESPONSAVEIS).')';
        }

        if (array_key_exists('reconsulta_util', $diagnostico)
            && ! is_bool($diagnostico['reconsulta_util'])) {
            $problemas[] = '`reconsulta_util` precisa ser booleano';
        }

        return $problemas;
    }

    /**
     * Diagnóstico GLOBAL por código, para os erros que NÃO são instabilidade da origem.
     *
     * Motivo de existir: o fallback genérico manda "refaça a consulta" — orientação correta para
     * um órgão fora do ar, e ERRADA (e cara) para o resto. Repetir um `606`/`607`/`620` falha
     * exatamente igual E é COBRADO; repetir um `601`/`603` também falha, porque o problema é
     * configuração nossa e nenhuma ação do usuário resolve. Dizer "tente de novo" nesses casos faz
     * o usuário pagar por um erro que nunca ia passar sozinho.
     *
     * Regra de redação: primeiro de quem é o problema, depois se adianta repetir. Nunca sugerir
     * repetição onde a repetição é inútil.
     *
     * Códigos de `retry` (600/605/609/610/613/614/615/618) não entram aqui — são tratados antes,
     * pelo ramo de "órgão fora do ar". Tabela canônica: docs/provedores/infosimples/README.md.
     *
     * Esta tabela é o SENTIDO PADRÃO do código. Origem que use o mesmo número com outro sentido
     * declara `FonteComDiagnostico::diagnosticoDe()` na própria classe, e o override vence aqui.
     *
     * @var array<int, array{0: string, 1: string}> código => [label, descrição]
     */
    private const DIAGNOSTICO_CODIGO = [
        601 => ['Indisponível (configuração)', 'A integração do OficialData com o provedor de consultas está com problema de autenticação. Não é nada no documento consultado e repetir não resolve — nossa equipe já tem o registro da falha.'],
        602 => ['Indisponível (configuração)', 'Esta consulta aponta para um serviço que o provedor não reconhece mais. É um problema nosso, não do documento; repetir não resolve.'],
        603 => ['Consulta não habilitada', 'Este serviço ainda não está habilitado no nosso contrato com o provedor. Não é nada no documento consultado, e repetir não resolve enquanto a habilitação não sair.'],
        604 => ['Indisponível (configuração)', 'A consulta não passou na validação do provedor antes de chegar ao órgão. É um problema nosso; repetir não resolve.'],
        606 => ['Consulta incompleta', 'Faltou um dado obrigatório que o órgão exige para esta consulta. É uma falha nossa de integração — repetir agora falharia igual e seria cobrado de novo.'],
        607 => ['Dado em formato inválido', 'O órgão recusou o formato de um dos dados enviados. É uma falha nossa de integração — repetir agora falharia igual e seria cobrado de novo.'],
        // O `608` nasceu como `if` hardcoded no presenter, escrito para os antecedentes criminais da
        // PF — a origem que o usa com mais frequência. Continua aqui, palavra por palavra, porque é
        // o texto que TODA fonte renderiza hoje e esta feature não é revisão de copy; o mesmo texto
        // passou a ser declarado por `AntecedentesPfFonte`, dona real dele. ⚠️ Nas fontes GOV.BR o
        // `608` pode ser a credencial do SOLICITANTE recusada, e aí falar em "ficha do alvo" está
        // errado — divergência registrada na spec, sem override até haver evidência.
        608 => ['Dados recusados pela origem', 'O órgão recusou os dados informados — nome, nome da mãe e data de nascimento precisam bater exatamente com o cadastro oficial do CPF. Corrija a ficha do alvo antes de repetir: sem correção a consulta falha de novo e é cobrada mesmo assim.'],
        617 => ['Provedor sobrecarregado', 'O provedor de consultas sinalizou sobrecarga e pediu contato. Não repita: nossa equipe precisa acionar o prestador.'],
        619 => ['Consulta desatualizada', 'O órgão mudou o formulário desta consulta e a nossa integração ainda não acompanhou. Repetir falharia igual e seria cobrado; a correção é nossa.'],
        620 => ['Bloqueada na origem', 'O órgão recusou especificamente esta consulta e o erro tende a persistir — normalmente falta uma autorização prévia no portal do próprio órgão. Repetir sem resolver isso falha de novo e é cobrado.'],
        621 => ['Comprovante indisponível', 'A consulta chegou ao órgão, mas o provedor não conseguiu gerar o documento de comprovação. Refaça mais tarde se precisar do comprovante.'],
        622 => ['Consulta repetida em excesso', 'Este mesmo documento foi consultado nesta fonte vezes demais em pouco tempo e o provedor bloqueou temporariamente. Aguarde antes de tentar de novo.'],
    ];
}
