<?php

namespace App\Services\Api;

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Support\Api\CamposDeAlvo;
use App\Support\PapelParticipante;
use Illuminate\Http\Request;

/**
 * O alvo de uma consulta pela API: quem é (cadastro da conta), a quem pertence e em que formato a
 * matriz e o motor o entendem. Extraído do `ExecutarConsultaController` em 11/11/2026, quando a busca
 * processual nacional passou a precisar do MESMO alvo — dois controllers montando o seu divergiriam
 * na ordem de `canal`/`user_id`, que decide quanto se cobra e de quem.
 */
class ResolvedorAlvoApi
{
    /**
     * A quem o alvo novo fica associado: o `cliente_id` informado (conferido contra a conta) ou a
     * empresa própria. `null` significa que não há a quem associar — e aí o cadastro não nasce.
     */
    public function clienteDoAlvo(User $dono, ?int $informado): ?int
    {
        if ($informado !== null) {
            // Conferir a posse é obrigatório: `cliente_id` vem do cliente, e sem esta linha uma
            // conta associaria o próprio alvo ao cliente de outra.
            return Cliente::where('user_id', $dono->id)->where('id', $informado)->exists() ? $informado : null;
        }

        return \App\Support\VinculoParticipante::donoPadrao($dono);
    }

    /** Participante ou Cliente já cadastrado com este documento — no mesmo usuário é um OU outro. */
    /**
     * Nome do cadastro onde o corpo não trouxe um. O `nome` que uma spec publica chega VAZIO do
     * {@see \App\Support\Api\CamposDeAlvo} quando o cliente não o manda, e no `array_merge` do
     * alvo apagava o nome do cadastro — tribunal que exige nome sumia do aceite e do orçamento
     * (busca nacional, revisão de 11/11/2026).
     *
     * @param  array<string, mixed>  $alvo
     * @return array<string, mixed>
     */
    public function comNomeDoCadastro(array $alvo, ?string $nome): array
    {
        $nome = trim((string) $nome);
        if ($nome !== '' && trim((string) ($alvo['nome'] ?? '')) === '') {
            $alvo['nome'] = $nome;
            $alvo['razao_social'] = trim((string) ($alvo['razao_social'] ?? '')) !== '' ? $alvo['razao_social'] : $nome;
        }

        return $alvo;
    }

    public function alvoExistente(User $user, string $documento): ?array
    {
        $cliente = Cliente::where('user_id', $user->id)->where('documento', $documento)->first();
        if ($cliente !== null) {
            return ['tipo' => 'cliente', 'id' => (int) $cliente->id, 'nome' => $cliente->nome ?? $cliente->razao_social];
        }

        $participante = Participante::where('user_id', $user->id)->where('documento', $documento)->first();

        return $participante === null
            ? null
            : ['tipo' => 'participante', 'id' => (int) $participante->id, 'nome' => $participante->razao_social];
    }

    /**
     * O alvo do lote precisa existir no cadastro: é ele que o motor consulta e onde o resultado é
     * persistido. Documento novo vira `Participante` — nunca `Cliente`, que é uma promoção
     * deliberada e não pode acontecer por causa de uma chamada de API.
     *
     * @return array{tipo: string, id: int, nome: ?string}
     */
    public function resolverAlvo(User $user, string $documento, string $tipoPessoa, ?string $nome, ?int $clienteId, string $fonte = 'api_publica'): array
    {
        $existente = $this->alvoExistente($user, $documento);
        if ($existente !== null) {
            return $existente;
        }

        $nome = trim((string) $nome) ?: null;

        // 🔴 Sem bloco `lgpd` desde 2026-11-09: a API não recebe mais `finalidade`, então não há
        // declaração para guardar. `origem_tipo = MANUAL` + `origem_ref.fonte = api_publica` é o
        // que sobra para dizer de onde o alvo veio. Alvo criado pela TELA continua gravando o
        // bloco — lá a declaração existe.
        $ref = ['fonte' => $fonte, 'criado_em' => now()->toIso8601String()];

        $participante = Participante::create([
            'user_id' => $user->id,
            'cliente_id' => $clienteId,
            'documento' => $documento,
            'tipo_documento' => $tipoPessoa,
            'razao_social' => $nome,
            'origem_tipo' => 'MANUAL',
            'origem_ref' => $ref,
            'papel' => PapelParticipante::PADRAO,
        ]);

        return ['tipo' => 'participante', 'id' => (int) $participante->id, 'nome' => $nome];
    }

    /**
     * Alvo no formato que a matriz e o motor já entendem — o mesmo de
     * `ConsultaController::contextoDePreco` mais a identidade do cadastro.
     *
     * @param  array{tipo: string, id: int, nome: ?string}  $referencia
     * @return array<string, mixed>
     */
    public function montarAlvo(Request $request, array $referencia, string $documento, string $tipoPessoa, User $dono, ?EspecificacaoApi $spec = null): array
    {
        $alvo = [
            'tipo' => $referencia['tipo'],
            'id' => $referencia['id'],
            'documento' => $documento,
            'tipo_pessoa' => $tipoPessoa,
            'razao_social' => $referencia['nome'],
            'nome' => $referencia['nome'],
        ];

        // Os campos de endereçamento vêm do {@see CamposDeAlvo}, que é a MESMA lista que o
        // orçamento usa. Enquanto cada controller montava a sua, o `imovel_finalidade` das duas do
        // RI Digital chegava ao executar e sumia no orçar — e orçar num formato próprio é orçar
        // outra coisa.
        // 🔴 As chaves decididas pelo SERVIDOR entram DEPOIS do payload, nunca antes. `array_merge`
        // deixa o segundo vencer, e `canal`/`user_id` decidem QUANTO se cobra e de QUEM: se um dia
        // uma spec publicar um parâmetro com um desses nomes, o cliente escolheria a própria margem
        // (ou o próprio pagador) mandando um campo. Nenhuma publica hoje — e é justamente por isso
        // que a ordem tem de ser esta, antes de alguém publicar sem perceber.
        $servidor = [
            // Quem paga, para o eixo de tier da margem.
            'user_id' => (int) $dono->id,
            // 🔴 A venda pela API paga a margem do CANAL (`config('api.margem_onr_pct')`), não a do
            // tier — quem integra é revendedor e precisa de margem própria em cima da nossa. Tem de
            // estar nos DOIS controllers: orçamento que não bate com a fatura é pior que não orçar.
            'canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API,
            // 🔴 Documento oficial é PEDIDO, e por isso decidido pelo servidor como `canal` e
            // `user_id`: ele soma R$ 0,10 ({@see \App\Support\Api\FaixaPrecoApi::taxaDoDocumento})
            // e, sem ele, nada é arquivado. Lido por nome próprio do payload, nunca por
            // `CamposDeAlvo`, senão uma spec que publicasse um parâmetro com este nome deixaria o
            // cliente escolher se paga a taxa.
            'documento_oficial' => $request->boolean('documento_oficial'),
        ];

        // Spec multi-fonte (busca nacional) não tem UMA fonte de cartório a condicionar.
        if ($spec?->chaveFonte() !== null) {
            $servidor['_preco_onr'] = [$spec->chaveFonte() => \App\Support\Consultas\PrecoOnr::condicao($spec->chaveFonte(), [
                'user_id' => (int) $dono->id,
                'canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API,
            ])];
        }

        return array_merge($alvo, CamposDeAlvo::daRequisicao($request, $spec), $servidor);
    }
}
