<?php

namespace App\Actions\Investigacao;

use App\Models\Cliente;
use App\Models\Investigacao;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\AtualizarFichaCadastralService;
use App\Services\Entitlements\EntitlementService;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\PrivCpfDataService;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;

/**
 * Guarda a RAIZ de uma investigação como `Cliente` — a entidade que organiza o caso.
 *
 * 🔴 **Só a raiz.** Os documentos descobertos dentro do quadro continuam virando `Participante`
 * pelo caminho canônico (`ConsultaController::resolverAlvo`), nó a nó, por clique explícito. A
 * razão está em `docs/produtos/investigacao/README.md` §8: uma rede de laranja profissional tem
 * centenas de participações (372 no maior alvo medido no dump) e despejá-las de uma vez faria o
 * teto de 300 nós do quadro virar teto de carteira. **A raiz não tem fan-out** — é UM documento,
 * digitado de propósito por quem abriu a diligência —, e por isso ela pode nascer sozinha.
 *
 * A ação NÃO decide se deve rodar: ela devolve um MOTIVO quando não roda, e quem chamou é que
 * escolhe o que dizer na tela. Recusa silenciosa aqui viraria "abri a investigação e o cliente
 * não apareceu", sem nada explicando o porquê.
 */
class GuardarRaizComoCliente
{
    /** Alvo provisório: a RFB publicou 6 dígitos, e cadastro sobre máscara não identifica ninguém. */
    public const MOTIVO_MASCARADO = 'mascarado';

    /**
     * Alvo provisório sem dígito NENHUM: a diligência começou só pelo nome/razão social.
     *
     * Separado de `mascarado` porque a saída é outra: lá o caminho é conferir os seis dígitos
     * publicados; aqui é descobrir o documento do zero. A tela precisa oferecer coisas diferentes,
     * e um motivo só para os dois faria as duas mensagens virarem a mesma frase vaga.
     */
    public const MOTIVO_SO_NOME = 'so_nome';

    /** PF sem finalidade LGPD declarada — dado pessoal não vira cadastro sem base legal. */
    public const MOTIVO_FINALIDADE = 'finalidade_pendente';

    /** Ninguém sabe de quem é o documento; cadastro anônimo é o que a tela nunca consegue desfazer. */
    public const MOTIVO_NOME = 'nome_pendente';

    /**
     * O documento já é `Participante` desta conta. Promover exige a checagem de movimento (notas
     * ligadas) e a mensagem própria que vivem no `resolverAlvo` — reimplementar as duas aqui seria
     * uma segunda verdade sobre a mesma invariante.
     */
    public const MOTIVO_JA_PARTICIPANTE = 'ja_participante';

    /** Teto de clientes do tier. Hoje `limiteClientes()` devolve `null` (ilimitado); amanhã, não. */
    public const MOTIVO_TETO = 'teto_do_plano';

    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly FichaCadastralPublica $fichasPublicas,
        private readonly AtualizarFichaCadastralService $ficha,
        private readonly PrivCpfDataService $identidadesPf,
    ) {}

    /**
     * @param  string  $nome  nome civil (PF) ou razão social (PJ) — nunca lido do documento
     * @param  string|null  $nascimento  `Y-m-d`; opcional, mas é o campo que `cadastro_pf` e a CND
     *                                   Federal exigem depois — informado aqui, poupa um beco lá
     * @return array{cliente: ?Cliente, motivo: ?string, criado: bool}
     */
    public function execute(
        User $user,
        Investigacao $investigacao,
        string $nome = '',
        ?string $nascimento = null,
    ): array {
        if ($investigacao->alvoEhCpfMascarado()) {
            return $this->recusa(self::MOTIVO_MASCARADO);
        }

        // 🔴 Sem documento não há cadastro possível, e a guarda é por `alvoTemDocumento()` e não
        // pelo tipo: uma linha com `alvo_tipo = documento` e coluna vazia (a coluna é nullable
        // desde 2026-08-26) escorregaria por uma checagem de tipo e cairia adiante com
        // `tipo_pessoa` deduzido de string vazia — cadastrando um PJ que ninguém pediu.
        if (! $investigacao->alvoTemDocumento()) {
            return $this->recusa(self::MOTIVO_SO_NOME);
        }

        $documento = Documento::normalizar((string) $investigacao->alvo_documento) ?? '';
        $tipoPessoa = strlen($documento) === 11 ? 'PF' : 'PJ';

        // 🔴 A data de nascimento é guardada ANTES de qualquer recusa, e a razão é que ela não
        // pertence ao cadastro: `priv_cpf_cadastro` é perfil do CPF, não do Cliente.
        //
        // Enquanto isto morava lá embaixo (só depois de CRIAR o cliente), quatro dos cinco
        // caminhos jogavam fora o que o usuário tinha acabado de digitar na abertura — já é
        // cliente, já é participante, sem nome, sem finalidade. O caso comum era o pior: o nome é
        // OPCIONAL na tela, então quem preenchia só o nascimento saía por `MOTIVO_NOME` e a data
        // sumia. Duas telas adiante o card da `Ficha da pessoa` pedia de novo o mesmo dado.
        //
        // Guardar não cadastra ninguém e não trata dado de terceiro: é o próprio alvo da
        // diligência que a pessoa acabou de digitar. As recusas abaixo continuam valendo para o
        // CADASTRO, que é o que elas sempre governaram.
        if ($tipoPessoa === 'PF' && trim((string) $nascimento) !== '') {
            $this->identidadesPf->lembrarIdentidade($documento, ['birthdate' => $nascimento]);
        }

        // Já é cliente desta conta: ligar é idempotente e não cria nem reclassifica nada. Vale
        // também para a reabertura — o segundo `criar()` do mesmo documento cai aqui.
        $existente = Cliente::where('user_id', $user->id)->where('documento', $documento)->first();

        if ($existente) {
            $this->ligar($investigacao, $existente);

            return ['cliente' => $existente, 'motivo' => null, 'criado' => false];
        }

        if (Participante::where('user_id', $user->id)->where('documento', $documento)->exists()) {
            return $this->recusa(self::MOTIVO_JA_PARTICIPANTE);
        }

        // PJ sem razão social digitada cai na ficha pública: ela é gratuita, cacheada por 12 h e o
        // canvas já a leu ao derivar a rede. Perguntar o que a origem publica de graça é atrito.
        $fichaPublica = $tipoPessoa === 'PJ' ? $this->dadosPublicos($documento) : [];
        $nome = trim($nome) ?: trim((string) ($fichaPublica['razao_social'] ?? ''));

        // 🔴 O NOME é conferido antes da finalidade, e a ordem é a mensagem: desde que abrir deixou
        // de exigir cadastro (2026-08-28), o caso comum é o quadro aberto só com o documento. Aí
        // faltam as duas coisas, e devolver `finalidade_pendente` mandaria a tela pedir base legal
        // para cadastrar NINGUÉM. Sem nome não há cadastro possível; a declaração vem junto com ele.
        if ($nome === '') {
            return $this->recusa(self::MOTIVO_NOME);
        }

        $finalidade = (string) $investigacao->finalidadeDeclarada();

        // A finalidade é da DILIGÊNCIA e é lida do banco, nunca do payload: o texto que vai para a
        // trilha tem de ser o mesmo que o usuário declarou, e não o que um cliente resolveu mandar.
        if ($tipoPessoa === 'PF'
            && mb_strlen($finalidade) < (int) config('advocacia.sensivel.finalidade_min', 10)) {
            return $this->recusa(self::MOTIVO_FINALIDADE);
        }

        $nome = mb_substr($nome, 0, 200);

        $cliente = DB::transaction(function () use (
            $user,
            $investigacao,
            $documento,
            $tipoPessoa,
            $nome,
            $finalidade,
        ) {
            // Chokepoint único dos fluxos que nascem cliente sozinhos (import XML, "decidir
            // depois"). Devolve `null` no teto do tier em vez de estourar — o caso degrada para
            // "investigação aberta, cadastro não criado", que é estado válido.
            $criado = $this->entitlements->firstOrCreateClienteComCap($user->id, $documento, [
                'tipo_pessoa' => $tipoPessoa,
                'nome' => $nome,
                'razao_social' => $tipoPessoa === 'PJ' ? $nome : null,
                'origem_tipo' => 'INVESTIGACAO',
                'origem_ref' => $this->origemRef($tipoPessoa, $finalidade, $investigacao),
                'ativo' => true,
            ]);

            if ($criado) {
                $this->ligar($investigacao, $criado);
            }

            return $criado;
        });

        if (! $cliente) {
            return $this->recusa(self::MOTIVO_TETO);
        }

        if ($fichaPublica !== []) {
            // Mesmo serviço da camada de consultas. Um segundo mapeador ficha→cliente divergiria
            // do primeiro no dia em que a RFB mudasse um campo, e só numa das duas telas.
            $this->ficha->aplicar($cliente, $fichaPublica);
        }

        // O NOME só existe depois das guardas acima (pode ter vindo da ficha pública do PJ), então
        // ele é gravado aqui. O nascimento já foi guardado lá em cima, antes das recusas — repetir
        // é inofensivo (o UPSERT é idempotente), mas guardar duas vezes o mesmo dado em pontos
        // diferentes é como a versão anterior perdia de vista quem escrevia o quê.
        if ($tipoPessoa === 'PF' && trim($nome) !== '') {
            $this->identidadesPf->lembrarIdentidade($documento, ['nome' => $nome]);
        }

        return ['cliente' => $cliente->refresh(), 'motivo' => null, 'criado' => true];
    }

    /** @return array{cliente: null, motivo: string, criado: false} */
    private function recusa(string $motivo): array
    {
        return ['cliente' => null, 'motivo' => $motivo, 'criado' => false];
    }

    private function ligar(Investigacao $investigacao, Cliente $cliente): void
    {
        if ((int) $investigacao->alvo_cliente_id !== (int) $cliente->id) {
            $investigacao->forceFill(['alvo_cliente_id' => $cliente->id])->save();
        }
    }

    /** @return array<string,mixed> */
    private function dadosPublicos(string $documento): array
    {
        $resposta = $this->fichasPublicas->consultar($documento);

        return ($resposta['status'] ?? null) === 'sucesso' && is_array($resposta['dados'] ?? null)
            ? $resposta['dados']
            : [];
    }

    /**
     * Espelha `ConsultaController::origemRefAlvo` — a trilha de um cliente nascido no canvas tem de
     * ser lida pelos mesmos consumidores (filtro Investigação em `/app/participantes`, badge de
     * volta ao quadro) que leem a dos participantes guardados nó a nó.
     *
     * @return array<string,mixed>
     */
    private function origemRef(string $tipoPessoa, string $finalidade, Investigacao $investigacao): array
    {
        $ref = [
            'fonte' => 'investigacao',
            'investigacao_id' => $investigacao->id,
            'investigacao_nome' => $investigacao->nome,
            'criado_em' => now()->toIso8601String(),
        ];

        if ($tipoPessoa === 'PF' && $finalidade !== '') {
            $ref['lgpd'] = [
                'finalidade' => $finalidade,
                'base_legal' => config('advocacia.sensivel.base_legal'),
                'declarado_em' => now()->toIso8601String(),
            ];
        }

        return $ref;
    }
}
