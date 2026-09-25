<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\FonteComDiagnostico;
use App\Support\Cnpj;

class CndFederalFonte extends FonteCertidaoInfoSimples implements FonteComDiagnostico
{
    public function chave(): string
    {
        return 'cnd_federal';
    }

    /**
     * O `611` da RFB/PGFN é regra dura do produto: significa "a Receita não conseguiu emitir a
     * certidão pela internet porque os dados que ela tem são insuficientes" — **INDETERMINADO,
     * nunca irregular**. Tratar como pendência acusaria de devedor quem apenas caiu num limite da
     * emissão online, que é o erro mais caro que uma consulta de regularidade pode cometer.
     *
     * O estado já é decidido em `config('consultas.codigos')` (611 → `indeterminado`, o
     * `normalizar()` da base persiste o bloco). Este override existe para o TEXTO: se o card de
     * falha aparecer, o global fala de instabilidade e "refazer" — aqui refazer não muda nada,
     * a emissão é presencial.
     *
     * @return array{rotulo:string,texto:string,responsavel:string}|null
     */
    public function diagnosticoDe(int $codigo, array $raw = []): ?array
    {
        if ($codigo !== 611) {
            return null;
        }

        return [
            'rotulo' => 'Certidão não emitida pela internet',
            'texto' => 'A Receita Federal informou que as informações disponíveis sobre este '
                .'contribuinte são insuficientes para emitir a certidão pela internet. Isso NÃO '
                .'significa débito nem irregularidade — significa que a emissão online não estava '
                .'disponível para este documento. A regularização/emissão é feita em uma unidade '
                .'da Receita; repetir a consulta devolve a mesma resposta.',
            'responsavel' => 'origem',
        ];
    }

    /**
     * No `611` a mensagem é só a frase da Receita: o `code_message` da InfoSimples ("Os dados estão
     * incompletos no site ou aplicativo de origem…") soava como falha técnica e abria o card antes
     * do que a Receita disse sobre o contribuinte (lote 763, 2026-09-24).
     */
    protected function mensagem(array $raw): ?string
    {
        $erros = array_filter(array_map('trim', array_map('strval', (array) ($raw['errors'] ?? []))));

        if ((int) ($raw['code'] ?? 0) === 611 && $erros !== []) {
            return implode('; ', $erros);
        }

        return parent::mensagem($raw);
    }

    public function slug(): string
    {
        return 'receita-federal/pgfn';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cnd_federal', 0.40);
    }

    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    public function aplicavelPara(array $alvo): bool
    {
        if (strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) !== 'PF') {
            return true;
        }

        return trim((string) ($alvo['birthdate'] ?? '')) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF'
            ? 'A CND Federal de pessoa física exige a data de nascimento.'
            : parent::motivoIndisponivel($alvo);
    }

    public function params(array $alvo): array
    {
        $params = parent::params($alvo) + ['preferencia_emissao' => '2via'];

        // PF usa o próprio CPF e exige nascimento; a regra de matriz é exclusiva do CNPJ.
        if (strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF') {
            $params['birthdate'] = trim((string) ($alvo['birthdate'] ?? ''));

            return $params;
        }

        // A CND RFB/PGFN é unificada por base e só é emitida para a MATRIZ (regra da Receita).
        // Consultar a filial retorna 620 ("A certidão deve ser emitida para o CNPJ da matriz"),
        // cobrado pela InfoSimples e irrecuperável por retry. A certidão da matriz vale para
        // todos os estabelecimentos; ResultadoDetalhePresenter::notaMatrizFederal explica no card.
        //
        // `matriz_filial` (quando presente) vem do `identificador_matriz_filial` da própria RFB,
        // propagado pelo cadastro — mais confiável que a ORDEM do CNPJ: já vimos empresa real
        // com ordem ≠ 0001 marcada MATRIZ pela Receita (e a filial "0001" correspondente sendo
        // outro estabelecimento). Usar só a ordem nesses casos troca pro CNPJ errado e a InfoSimples
        // nunca emite — reconsulta ilimitada (classe `retry`) que nunca teria sucesso.
        $ehFilial = isset($alvo['matriz_filial'])
            ? $alvo['matriz_filial'] === 'filial'
            : Cnpj::ehFilial($params['cnpj']);

        if ($ehFilial) {
            $params['cnpj'] = Cnpj::matriz($params['cnpj']);
        }

        return $params;
    }

    protected function mapearSucesso(array $data): array
    {
        return [
            // status = `tipo` (Negativa / Positiva com efeitos / Positiva); fallback p/ conseguiu_emitir.
            'status' => $this->statusCertidao($data),
            'certidao_codigo' => $data['certidao_codigo'] ?? null,
            'emissao_data' => $data['emissao_data'] ?? null,
            'data_validade' => $data['validade_data'] ?? ($data['validade'] ?? null),
            'conseguiu_emitir' => (bool) ($data['conseguiu_emitir_certidao_negativa'] ?? false),
            'debitos_pgfn' => (bool) ($data['debitos_pgfn'] ?? false),
            'debitos_rfb' => (bool) ($data['debitos_rfb'] ?? false),
            'mensagem' => $data['mensagem'] ?? null,
            'situacao' => $data['situacao'] ?? null,
        ];
    }
}
