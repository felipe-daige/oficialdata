<?php

namespace App\Services\Publico;

use App\Support\Cpf;
use App\Support\Documento;

/**
 * Ficha pública do CNPJ digitado no /cadastro, para preencher a razão social e AVISAR sobre a
 * situação cadastral. Grátis: é a mesma `ConsultaCnpjPublicaService` (minhareceita.org, cache de
 * 12h) que já serve o `/consulta/{cnpj}` aberto — nenhuma origem paga é tocada aqui.
 *
 * 🔴 O resultado disto NUNCA barra o cadastro (decisão de 2026-09-08). A minhareceita republica o
 * dado aberto da RFB, que atrasa semanas: empresa aberta na semana passada volta como
 * `nao_encontrado` e barrá-la seria recusar cliente legítimo pelo atraso de terceiro. Quem barra
 * é só o dígito verificador, que é matemática e não depende de ninguém — ver `DocumentoValido`.
 *
 * Pelo mesmo motivo, origem fora do ar sai em SILÊNCIO: sem aviso e sem erro, o formulário segue
 * como se o campo nunca tivesse sido consultado.
 */
final class PrefillCadastroService
{
    public function __construct(private readonly ConsultaCnpjPublicaService $consulta) {}

    /**
     * @return array{ok:bool, tipo_pessoa:?string, status:?string, razao_social:?string,
     *               situacao:?string, ativa:?bool, local:?string, socio_confere:?bool, aviso:?string,
     *               persona_sugerida:?string}
     */
    public function execute(string $documento, ?string $cpfResponsavel = null): array
    {
        if (! Documento::valido($documento)) {
            return $this->resposta(ok: false);
        }

        // CPF não tem ficha pública gratuita: a identidade de PF só sai por fonte paga, e o
        // cadastro não é lugar de gastar. Responde PF e não chama origem nenhuma.
        if (Documento::ehCpf($documento)) {
            return $this->resposta(tipoPessoa: 'PF');
        }

        $ficha = $this->consulta->consultar(Documento::normalizar($documento));
        $status = (string) ($ficha['status'] ?? 'indisponivel');
        $dados = is_array($ficha['dados'] ?? null) ? $ficha['dados'] : [];

        if ($status === 'indisponivel') {
            return $this->resposta(tipoPessoa: 'PJ', status: $status);
        }

        if ($status !== 'sucesso') {
            return $this->resposta(
                tipoPessoa: 'PJ',
                status: $status,
                aviso: 'A Receita Federal ainda não publicou esse CNPJ. Empresa aberta há poucos dias costuma demorar a aparecer — você pode seguir com o cadastro.',
            );
        }

        $situacao = trim((string) ($dados['situacao_cadastral'] ?? '')) ?: null;
        $ativa = $situacao !== null && mb_strtoupper($situacao) === 'ATIVA';

        return $this->resposta(
            tipoPessoa: 'PJ',
            status: $status,
            razaoSocial: trim((string) ($dados['razao_social'] ?? '')) ?: null,
            situacao: $situacao,
            ativa: $ativa,
            local: $this->local($dados),
            socioConfere: $this->socioConfere($dados, $cpfResponsavel),
            aviso: $ativa ? null : ($situacao === null
                ? null
                : 'Situação cadastral na Receita Federal: '.$situacao.'. Você pode seguir com o cadastro.'),
            personaSugerida: \App\Support\Cadastro\PersonaPorCnae::sugerir(
                collect($dados['cnaes'] ?? [])->firstWhere('principal', true)['codigo'] ?? null
            ),
        );
    }

    private function local(array $dados): ?string
    {
        $municipio = trim((string) data_get($dados, 'endereco.municipio'));
        $uf = trim((string) data_get($dados, 'endereco.uf'));

        if ($municipio === '' || $uf === '') {
            return $municipio ?: null;
        }

        return $municipio.'/'.$uf;
    }

    /**
     * O CPF informado como responsável consta no quadro societário?
     *
     * A RFB publica o sócio PF com o CPF MASCARADO (`***408627**`) — só as 6 posições do meio.
     * É o bastante para confirmar (foi assim que o cadastro do usuário #573 foi conferido), e
     * insuficiente para descobrir um CPF que já não se tenha em mãos, então nada aqui vaza dado
     * pessoal: a pergunta é fechada e quem trouxe o CPF foi o próprio visitante.
     *
     * `null` quando não há o que comparar. Sócio PJ é ignorado: a máscara tem outro formato.
     */
    private function socioConfere(array $dados, ?string $cpfResponsavel): ?bool
    {
        $cpf = Cpf::valido((string) $cpfResponsavel) ? preg_replace('/\D/', '', (string) $cpfResponsavel) : null;
        $qsa = is_array($dados['qsa'] ?? null) ? $dados['qsa'] : [];

        if ($cpf === null || $qsa === []) {
            return null;
        }

        $meio = substr($cpf, 3, 6);

        foreach ($qsa as $socio) {
            if (($socio['tipo'] ?? null) !== 'PF') {
                continue;
            }

            if (substr(preg_replace('/[^0-9*]/', '', (string) ($socio['cpf_cnpj'] ?? '')), 3, 6) === $meio) {
                return true;
            }
        }

        return false;
    }

    private function resposta(
        bool $ok = true,
        ?string $tipoPessoa = null,
        ?string $status = null,
        ?string $razaoSocial = null,
        ?string $situacao = null,
        ?bool $ativa = null,
        ?string $local = null,
        ?bool $socioConfere = null,
        ?string $aviso = null,
        ?string $personaSugerida = null,
    ): array {
        return [
            'ok' => $ok,
            'tipo_pessoa' => $tipoPessoa,
            'status' => $status,
            'razao_social' => $razaoSocial,
            'situacao' => $situacao,
            'ativa' => $ativa,
            'local' => $local,
            'socio_confere' => $socioConfere,
            'aviso' => $aviso,
            'persona_sugerida' => $personaSugerida,
        ];
    }
}
