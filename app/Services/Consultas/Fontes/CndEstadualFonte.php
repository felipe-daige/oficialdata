<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\FonteComDiagnostico;
use App\Services\Consultas\Contracts\FonteLeComprovante;
use App\Services\Consultas\Fontes\Concerns\CredencialGovBr;
use App\Services\Consultas\JanelaPortal;

class CndEstadualFonte extends FonteCertidaoInfoSimples implements \App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem, FonteComDiagnostico, FonteLeComprovante
{
    use CredencialGovBr;

    public function chave(): string
    {
        return 'cnd_estadual';
    }

    public function slug(): string
    {
        return 'sefaz/certidao-debitos'; // fallback; o slug real é por-UF (slugPara)
    }

    public function slugPara(array $alvo): string
    {
        // Doc InfoSimples: endpoint por UF (sefaz/{uf}/certidao-debitos) p/ as 27 UFs.
        $uf = strtolower((string) ($alvo['uf'] ?? ''));

        return $uf !== '' ? "sefaz/{$uf}/certidao-debitos" : $this->slug();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cnd_estadual', 0.40);
    }

    public function aplicavelPara(array $alvo): bool
    {
        // Cobertura InfoSimples por UF é parcial — só aplica quando a UF do alvo está
        // na lista coberta (config/consultas.php → cnd_estadual.ufs_cobertas). UF vazia
        // ou fora da lista → pula (sem chamar/cobrar).
        if (! $this->ufCoberta($alvo)) {
            return false;
        }

        // 🔴 E a UF que exige LOGIN GOV.BR só é consultável com a credencial em mãos. Medido em
        // 2026-08-28 (lote 432): MG devolve `606` **FATURADO em R$ 0,28** — "Um dos pares de
        // parâmetros deve ser informado para login no gov.br" — quando a chamada sai sem ela. Sem
        // credencial a fonte fica INDISPONÍVEL, que custa R$ 0, em vez de queimar a chamada.
        if ($this->exigeGovBr($alvo) && ! $this->temCredencialGovBr()) {
            return false;
        }

        // 🔴 E o portal da UF precisa estar ABERTO. A SEFAZ-SP atende dias úteis das 6h às 21h
        // (rodapé do próprio comprovante, lote 382/2026-08-25); fora disso a chamada sai, é
        // faturada e volta sem certidão. Pular aqui, no mesmo gate da cobertura, é o que garante
        // que o job não chame nem cobre (e estorne, no lote avulso) e que o catálogo já mostre a
        // fonte indisponível com o horário. UF sem janela declarada segue consultável 24h.
        return $this->janelaFechada($alvo) === null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        $uf = strtoupper((string) ($alvo['uf'] ?? ''));

        if ($uf === '') {
            return 'CND Estadual não consultada: UF do contribuinte não identificada.';
        }

        if (! $this->ufCoberta($alvo)) {
            return "CND Estadual não disponível para a UF {$uf} no provedor.";
        }

        if ($this->exigeGovBr($alvo) && ! $this->temCredencialGovBr()) {
            return "A SEFAZ-{$uf} só emite a certidão com login GOV.BR do solicitante, e a "
                .'credencial de sistema não está configurada.';
        }

        // Cobertura existe e mesmo assim não é aplicável: só sobra a janela do portal. O `??`
        // é rede — se um motivo novo entrar no `aplicavelPara` sem passar por aqui, a tela diz
        // "indisponível" em vez de mentir um horário.
        return 'CND Estadual não consultada: '
            .($this->janelaFechada($alvo) ?? "a SEFAZ-{$uf} não está disponível para consulta agora.");
    }

    /** UF do alvo dentro da cobertura contratada do provedor. */
    private function ufCoberta(array $alvo): bool
    {
        $uf = strtoupper((string) ($alvo['uf'] ?? ''));

        return $uf !== '' && in_array($uf, (array) config('consultas.cnd_estadual.ufs_cobertas', []), true);
    }

    /**
     * UF cujo portal exige login GOV.BR do solicitante — lista MEDIDA em
     * `consultas.cnd_estadual.ufs_govbr`: MG e PE medidas (lotes 432 e 1014).
     *
     * 🔴 Não deduzir da UF nem mandar a credencial para todas: param que a origem não espera é
     * mudança de comportamento em 26 UFs que hoje funcionam, para consertar uma.
     */
    private function exigeGovBr(array $alvo): bool
    {
        $uf = strtoupper((string) ($alvo['uf'] ?? ''));

        return $uf !== '' && in_array($uf, (array) config('consultas.cnd_estadual.ufs_govbr', []), true);
    }

    /**
     * Motivo de o portal estadual estar fechado NESTE momento, ou `null` quando está aberto — ou
     * quando a UF não tem janela declarada, que hoje é o caso de 26 das 27.
     */
    private function janelaFechada(array $alvo): ?string
    {
        $janela = JanelaPortal::para($this->chave(), (string) ($alvo['uf'] ?? ''));

        return $janela === null || $janela->aberta() ? null : $janela->motivoFechada();
    }

    /**
     * O slug por UF (`sefaz/{uf}/certidao-debitos`) aceita `cpf`, `cnpj` ou `ie` (contrato colado do
     * painel em 2026-08-22). A venda para PF segue o gate de env, como nas demais certidões.
     *
     * ⚠️ **SC** ainda pede `cpf_emissao`/`preferencia_emissao`, que esta classe não manda — lacuna
     * anterior ao PF e válida para os dois tipos de pessoa. **MG** foi fechada em 2026-08-28.
     */
    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    public function params(array $alvo): array
    {
        // SEFAZ exige a UF do domicílio do participante.
        $params = parent::params($alvo) + ['uf' => strtoupper((string) ($alvo['uf'] ?? ''))];

        // 🔴 A credencial autentica QUEM CONSULTA, nunca o alvo — ele segue em `cnpj`/`cpf`. Vai só
        // nas UFs medidas (`ufs_govbr`): mandar param que a origem não espera nas outras 26 é
        // arriscar quem já funciona para consertar uma.
        return $this->exigeGovBr($alvo) ? $params + $this->credencialGovBr() : $params;
    }

    /**
     * `620` de AUTORIZAÇÃO PENDENTE vira estado acionável, não falha.
     *
     * 🔴 Medido em 2026-08-28 (lote 433), depois de a credencial fechar o `606`:
     *
     *   620 · billable R$ 0,28 · *"É necessário, ao menos uma vez, realizar um acesso manual no
     *   portal da SEFAZ / MG (https://cdt.fazenda.mg.gov.br) e autorizar o acesso ao sistema com
     *   este login GOV.BR."*
     *
     * É a mesma porta do SIGEF: o titular do login autoriza UMA vez no portal e a consulta passa a
     * funcionar. Mostrar "erro" aqui esconde do usuário a única ação que resolve — e repetir antes
     * de autorizar falha igual, cobrando de novo.
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'erro_participante' && $this->ehAutorizacaoPendente($raw)) {
            return $this->bloco([
                'status' => 'AUTORIZACAO_PENDENTE',
                'uf' => strtoupper((string) ($raw['uf'] ?? '')),
                'mensagem' => 'Autorize uma vez o acesso a este serviço no portal da SEFAZ com o '
                    .'login GOV.BR e refaça a consulta.',
                'url_autorizacao' => $this->urlAutorizacao($raw),
                'detalhe_origem' => $this->mensagem($raw),
            ]);
        }

        return parent::normalizar($raw, $status);
    }

    /**
     * Órgãos com pendência impressos na página da SEFAZ, quando a certidão NÃO saiu.
     *
     * 🔴 Lote 947 (2026-10-14, SEF/SC): a InfoSimples devolve só `conseguiu_emitir: false` e "este
     * contribuinte possui débitos"; o card tratava como recusa sem motivo. Mas a página do SAT
     * lista o órgão (TJSC) e o link do boleto — o motivo é público. Só HTML, só a tabela
     * `grpDebitos` do SAT: sem ela o bloco volta como veio, e a recusa segue indeterminada
     * (lote 382, SEFAZ-SP: a mesma frase genérica para devedor e para quem não tem IE).
     */
    public function completarComComprovante(array $bloco, string $caminhoArquivo): array
    {
        if (($bloco['conseguiu_emitir'] ?? null) !== false
            || ! str_ends_with(strtolower($caminhoArquivo), '.html')
            || ! is_readable($caminhoArquivo)) {
            return $bloco;
        }

        $pendencias = self::pendenciasDaPagina((string) file_get_contents($caminhoArquivo));

        return $pendencias === [] ? $bloco : ['status' => 'Positiva', 'pendencias' => $pendencias] + $bloco;
    }

    /** @return list<array{orgao: string, contato: string, url: ?string}> */
    public static function pendenciasDaPagina(string $html): array
    {
        if (! str_contains($html, 'grpDebitos_gridView')) {
            return [];
        }

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $celulas = (new \DOMXPath($dom))->query('//table[contains(@id, "grpDebitos_gridView")]//tbody//td');

        $pendencias = [];
        foreach ($celulas ?: [] as $td) {
            $orgao = '';
            $contato = '';
            foreach ($td->childNodes as $no) {
                // Antes do primeiro <br> é o NOME do órgão; o resto é o contato.
                if ($orgao === '' && $no->nodeName === 'br') {
                    $orgao = trim($contato);
                    $contato = '';

                    continue;
                }
                $contato .= $no->textContent;
            }
            if ($orgao === '') {
                [$orgao, $contato] = [trim($contato), ''];
            }
            if ($orgao === '') {
                continue;
            }

            $link = $td->getElementsByTagName('a')->item(0);
            $url = $link instanceof \DOMElement ? trim($link->getAttribute('href')) : '';

            $pendencias[] = [
                'orgao' => $orgao,
                'contato' => preg_replace(['/\s+/u', '/\s+([.,;])/u'], [' ', '$1'], trim($contato)),
                'url' => str_starts_with($url, 'http') ? $url : null,
            ];
        }

        return $pendencias;
    }

    protected function mapearSucesso(array $data): array
    {
        return [
            'uf' => $data['uf'] ?? null,
            'status' => $this->statusCertidao($data), // Negativa / Positiva com efeitos / Positiva
            'certidao_codigo' => $data['certidao_codigo'] ?? null,
            'emissao_data' => $data['emissao_data'] ?? null,
            'data_validade' => $data['validade_data'] ?? ($data['validade'] ?? null),
            'conseguiu_emitir' => (bool) ($data['conseguiu_emitir_certidao_negativa'] ?? false),
            'mensagem' => $data['mensagem'] ?? null,
        ];
    }
}
