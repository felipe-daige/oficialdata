<?php

namespace App\Support;

use App\Models\Cliente;
use App\Models\Participante;

/**
 * Ficha cadastral de um alvo a partir do que o cadastro local JÁ sabe — zero consulta, zero custo.
 *
 * Morava em `ConsultaController::fichaCadastralAlvo()`, privada, quando só a etapa 2 de
 * `/app/consultas` desenhava a identidade do documento. Saiu de lá em 2026-08-25, quando o dossiê
 * da Busca de Bens passou a abrir pela mesma ficha: duas telas montando "quem é este CNPJ" a partir
 * das mesmas colunas divergiriam no primeiro campo novo, e a que ficasse para trás mostraria uma
 * identidade diferente da outra sobre o MESMO documento ([[feedback-fonte-unica-entre-features]]).
 *
 * Quem renderiza é `autenticado.consulta.partials._ficha-alvo` nos dois lugares.
 *
 * 🔴 `$editavel` é do CONSUMIDOR, não do dado. IE e IM são os únicos campos que a RFB não publica e
 * que o usuário preenche à mão — o painel de consultas abre esse formulário porque é onde a
 * consulta vai usá-los; o dossiê é leitura, e um segundo formulário para o mesmo par de campos é
 * onde dois estados do mesmo dado nascem.
 */
final class FichaCadastralAlvo
{
    /**
     * @param  string  $tipo  'participante' | 'cliente' — decide a rota de edição do cadastro
     * @return array<string, mixed>
     */
    public static function de(Participante|Cliente $entidade, string $tipo, bool $editavel = true): array
    {
        $digitos = Documento::normalizar((string) $entidade->documento);
        $ehCpf = strlen($digitos) === 11;
        $documento = $ehCpf ? Cpf::formatar($digitos) : Cnpj::formatar($digitos);

        $municipio = trim((string) $entidade->municipio);
        $uf = strtoupper(trim((string) $entidade->uf));
        $local = trim($municipio.($municipio !== '' && $uf !== '' ? '/' : '').$uf);

        $cnae = trim((string) $entidade->cnae_principal);
        $cnaeDescricao = trim((string) $entidade->cnae_principal_descricao);
        $cnaeLinha = trim($cnae.($cnae !== '' && $cnaeDescricao !== '' ? ' — ' : '').$cnaeDescricao);

        $capital = $entidade->capital_social !== null ? (float) $entidade->capital_social : null;

        // Telefone vem cru do cadastro (só dígitos). Formata quando dá; qualquer outro tamanho
        // (ramal, número estrangeiro) segue como está — melhor mostrar o dado que escondê-lo.
        $telefone = preg_replace('/\D/', '', (string) ($entidade->telefone ?? ''));
        $telefone = match (strlen($telefone)) {
            10 => '('.substr($telefone, 0, 2).') '.substr($telefone, 2, 4).'-'.substr($telefone, 6),
            11 => '('.substr($telefone, 0, 2).') '.substr($telefone, 2, 5).'-'.substr($telefone, 7),
            default => trim((string) ($entidade->telefone ?? '')),
        };

        $regimeNota = trim((string) ($entidade->regime_tributario_nota ?? ''));

        $itens = [
            ['label' => 'Nome fantasia', 'valor' => (string) ($entidade->nome_fantasia ?? '')],
            ['label' => 'Município/UF', 'valor' => $local],
            ['label' => 'CNAE principal', 'valor' => $cnaeLinha],
            ['label' => 'Porte', 'valor' => (string) ($entidade->porte ?? '')],
            ['label' => 'Natureza jurídica', 'valor' => (string) ($entidade->natureza_juridica ?? '')],
            ['label' => 'Início de atividade', 'valor' => $entidade->data_inicio_atividade?->format('d/m/Y') ?? ''],
            ['label' => 'Capital social', 'valor' => $capital !== null && $capital > 0 ? Dinheiro::brl($capital) : ''],
            ['label' => 'Telefone', 'valor' => $telefone],
        ];

        return [
            'razao' => trim((string) ($entidade->razao_social ?: ($entidade->nome ?? ''))) ?: $documento,
            'documento' => $documento,
            'tipo_pessoa' => $ehCpf ? 'PF' : 'PJ',
            'situacao' => trim((string) ($entidade->situacao_cadastral ?? '')) ?: null,
            'regime' => trim((string) ($entidade->regime_tributario ?? '')) ?: null,
            'regime_nota' => $regimeNota ?: null,
            // Regime inferido pelo sistema (RFB não publica) NUNCA aparece sem a marca "(estimado)"
            // — ver docs/plataforma/camada-consultas/regime-estimado.md. `origem` é a fonte canônica; a nota é
            // fallback para cadastro antigo, gravado antes da coluna existir.
            'regime_estimado' => strtolower((string) ($entidade->regime_tributario_origem ?? '')) === 'estimado'
                || (bool) preg_match('/^estimado/i', $regimeNota),
            'itens' => array_values(array_filter($itens, fn (array $i) => trim($i['valor']) !== '')),
            'ultima_consulta' => $entidade->ultima_consulta_em?->format('d/m/Y H:i'),
            // IE/IM: os únicos campos que a ficha deixa editar (a RFB não publica nenhum dos dois).
            // Em CPF a ficha abre só para a IM — ver o guard de `salvarInscricoes`.
            'editavel' => $editavel,
            'edita_inscricao_estadual' => ! $ehCpf,
            'inscricao_estadual' => (string) ($entidade->inscricao_estadual ?? ''),
            'inscricao_municipal' => (string) ($entidade->inscricao_municipal ?? ''),
            'salvar_url' => route('app.consulta.alvo.inscricoes', ['tipo' => $tipo, 'id' => $entidade->id]),
            // Tudo que é da RFB se edita no CRUD de cadastro, não aqui.
            'editar_url' => $tipo === 'participante'
                ? route('app.participante.editar', ['id' => $entidade->id])
                : route('app.cliente.edit', ['id' => $entidade->id]),
        ];
    }

    /**
     * Completa a ficha com o que a RFB já publicou, para os campos que o cadastro local não tem.
     *
     * 🔴 As duas fontes existem e não são a mesma: as colunas de `clientes`/`participantes` só se
     * preenchem por consulta cadastral, e o cache gratuito da Minha Receita (que o grafo lê) pode
     * já saber tudo sobre o mesmo CNPJ. Sem esta costura o dossiê abria com "Cadastro ainda sem
     * dados da Receita para este documento" logo acima de uma rede exibindo razão social, situação
     * ATIVA, capital e CNAE — dado que se contradiz na mesma tela é pior que dado ausente.
     *
     * ⚠️ **Só COMPLETA, nunca sobrescreve.** O que o usuário mantém no cadastro vence: a origem
     * entra onde há buraco, e um campo preenchido localmente não é trocado por uma versão de cache
     * que pode estar mais velha.
     *
     * @param  array<string, mixed>  $ficha
     * @param  array{itens?: array<string, string>, situacao?: string|null}  $origem
     * @return array<string, mixed>
     */
    public static function completar(array $ficha, array $origem): array
    {
        $jaTem = array_column($ficha['itens'] ?? [], 'label');

        foreach ((array) ($origem['itens'] ?? []) as $label => $valor) {
            if (trim((string) $valor) === '' || in_array($label, $jaTem, true)) {
                continue;
            }

            $ficha['itens'][] = ['label' => (string) $label, 'valor' => (string) $valor];
        }

        $ficha['situacao'] ??= null;
        $ficha['situacao'] = $ficha['situacao'] ?: ($origem['situacao'] ?? null);

        return $ficha;
    }
}
