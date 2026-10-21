<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteDadosInfoSimples;

/**
 * CAR — Demonstrativo da situação do imóvel no Cadastro Ambiental Rural.
 *
 * É o complemento gordo da `car_imovel`. Aquela responde "este CAR existe e está ativo?"; esta
 * responde **"a Reserva Legal está regular?"** — que é a pergunta que trava compra de fazenda,
 * financiamento rural e due diligence ambiental. Sem ela o cliente sabe que o imóvel tem cadastro e
 * não sabe se o cadastro tem passivo.
 *
 * Contrato da doc pública InfoSimples (`infosimples.com/consultas/car-demonstrativo/`, colhida em
 * 2026-07-30, sem chamada de descoberta):
 * - param único: **`car`** (o mesmo número da `car_imovel`, então o campo do alvo já existe);
 * - `data[0]`: `car`, `situacao`, `condicao_cadastro`, `area_preservacao_permanente` (+ as duas
 *   quebras `_area_remanescente_vegetacao_nativa` e `_area_rural_consolidada`), `area_uso_restrito`,
 *   e os objetos `imovel{}` (área, módulos fiscais, lat/long, datas de registro/retificação/análise),
 *   `regularidade_ambiental{}`, `reserva{}`, `restricoes{}`, `solo{}`.
 *
 * ⚠️ **A doc pública mente sobre obrigatoriedade** — já custou `606` FATURADO duas vezes na
 * `sncr/ccir`. Ela vale para a GRAFIA do param e o shape da resposta; o guard de obrigatoriedade é
 * sempre nosso (`aplicavelPara`).
 *
 * Fonte de **DADO**, não certidão: `situacao`/`condicao_cadastro` descrevem o cadastro ambiental, e
 * traduzir isso em "regular/irregular" seria inventar veredito sobre passivo ambiental — quem
 * responde por embargo e autuação é o `ibama_*`. O usuário lê os números e decide.
 *
 * 📄 **Variante PDF é o MESMO endpoint com outro slug** (`car/demonstrativo-pdf`): mesma entrada,
 * mesma resposta, mais o documento. Não vira fonte separada no catálogo — seria cobrar duas vezes
 * pela mesma pergunta. Fica em `advocacia.car.demonstrativo_pdf` (env), para trocar sem deploy
 * quando/se o comprovante em PDF virar requisito.
 *
 * **Dois caminhos, trocados por env sem deploy** (`CONSULTAS_CAR_DEMONSTRATIVO_PROVIDER`):
 * - `sicar_demonstrativo` (default desde 2026-10-20): a consulta pública do car.gov.br com
 *   reCAPTCHA v2 comprado (`SicarDemonstrativoProvider`), mesmo envelope, mais Reserva Legal
 *   mínima e sobreposições. A origem só daria PDF com um segundo token: o comprovante é o NOSSO.
 * - `infosimples`: a revenda, R$ 0,24 por chamada, com `site_receipt`.
 */
class CarDemonstrativoFonte extends FonteDadosInfoSimples implements FonteComprovanteFicha, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'car_demonstrativo';
    }

    public function slug(): string
    {
        return config('advocacia.car.demonstrativo_pdf', false)
            ? 'car/demonstrativo-pdf'
            : 'car/demonstrativo';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.car_demonstrativo', 1.00);
    }

    public function provider(): string
    {
        return (string) config('consultas.car_demonstrativo_provider', 'infosimples');
    }

    /** No caminho próprio não há token de revenda a exigir — só a liberação ao público. */
    public function pronta(): bool
    {
        if ($this->provider() === 'sicar_demonstrativo') {
            return $this->validadaParaPublico();
        }

        return parent::pronta() && $this->validadaParaPublico();
    }

    /** O número do CAR carrega hífens que fazem parte da grafia — só apara espaços. */
    private function carDe(array $alvo): string
    {
        return trim((string) ($alvo['car'] ?? ''));
    }

    public function params(array $alvo): array
    {
        return ['car' => $this->carDe($alvo)];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->carDe($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O demonstrativo exige o número de inscrição do imóvel no Cadastro Ambiental Rural (CAR).';
    }

    protected function mapearSucesso(array $data): array
    {
        $imovel = is_array($data['imovel'] ?? null) ? $data['imovel'] : [];
        $reserva = is_array($data['reserva'] ?? null) ? $data['reserva'] : [];
        $ambiental = is_array($data['regularidade_ambiental'] ?? null) ? $data['regularidade_ambiental'] : [];
        $solo = is_array($data['solo'] ?? null) ? $data['solo'] : [];
        $sobreposicoes = is_array($data['sobreposicoes'] ?? null) ? $data['sobreposicoes'] : [];

        return [
            'identificadores' => array_filter([
                'car' => $data['car'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'dados' => array_filter([
                'situacao' => $data['situacao'] ?? null,
                'condicao_cadastro' => $data['condicao_cadastro'] ?? null,
                'area' => $imovel['area'] ?? null,
                'modulos_fiscais' => $imovel['modulos_fiscais'] ?? null,
                'municipio' => $imovel['endereco_municipio'] ?? null,
                'uf' => $imovel['endereco_uf'] ?? null,
                'registro_data' => $imovel['registro_data'] ?? null,
                'retificacao_data' => $imovel['retificacao_data'] ?? null,
                'analise_data' => $imovel['analise_data'] ?? null,
                // Áreas ambientais: o motivo da consulta. Guardadas como vieram (a origem já manda
                // número), sem somar nem derivar — conta nossa sobre área viraria laudo, e não é.
                'area_preservacao_permanente' => $data['area_preservacao_permanente'] ?? null,
                'app_remanescente_vegetacao_nativa' => $data['area_preservacao_permanente_area_remanescente_vegetacao_nativa'] ?? null,
                'app_area_rural_consolidada' => $data['area_preservacao_permanente_area_rural_consolidada'] ?? null,
                'area_uso_restrito' => $data['area_uso_restrito'] ?? null,
                // ⚠️ Os objetos aninhados são ACHATADOS em campos próprios porque são o PRODUTO da
                // consulta — o passivo de reserva legal é o número que trava financiamento rural e
                // compra de fazenda. O smoke de 2026-07-30 mostrou o card exibindo
                // "situacao: Aprovada; area legal declarada: 467.28" (serialização genérica, sem
                // acento, underscore virando espaço) justamente na linha mais cara. Mesma lição do
                // quadro societário da JUCESP.
                'reserva_legal_situacao' => $reserva['situacao'] ?? null,
                // Só o caminho próprio traz: o mínimo que a lei exige é a régua do passivo.
                'reserva_legal_minima' => $reserva['area_minima_lei'] ?? null,
                'reserva_legal_declarada' => $reserva['area_legal_declarada'] ?? null,
                'reserva_legal_proposta' => $reserva['area_legal_proposta'] ?? null,
                'reserva_legal_averbada' => $reserva['area_averbada'] ?? null,
                'reserva_legal_nao_averbada' => $reserva['area_nao_averbada'] ?? null,
                // Positivo = EXCEDENTE (sobra de vegetação), negativo = PASSIVO (déficit), como o
                // site do SICAR exibe. O sinal é o veredito ambiental do imóvel: nunca o absoluto.
                'passivo_reserva_legal' => $ambiental['passivo_excedente_reserva_legal'] ?? null,
                'reserva_legal_recompor' => $ambiental['area_reserva_legal_recompor'] ?? null,
                'app_recompor' => $ambiental['area_preservacao_permanente_recompor'] ?? null,
                'solo_area_nativa' => $solo['area_nativa'] ?? null,
                'solo_area_uso' => $solo['area_uso'] ?? null,
                'solo_servidao_administrativa' => $solo['area_servidao_administrativa'] ?? null,
                // Sobreposições (caminho próprio): terra indígena e unidade de conservação são o que
                // deixa o cadastro "Pendente"; com outro imóvel, é sinal de disputa de divisa.
                'sobreposicao_outros_imoveis' => $sobreposicoes['outros_imoveis'] ?? null,
                'sobreposicao_terra_indigena' => $sobreposicoes['terra_indigena'] ?? null,
                'sobreposicao_unidade_conservacao' => $sobreposicoes['unidade_conservacao'] ?? null,
                'sobreposicao_assentamento' => $sobreposicoes['assentamento'] ?? null,
                // `restricoes` não apareceu preenchido em nenhum smoke: shape desconhecido, então
                // segue guardado inteiro em vez de virar campo com rótulo inventado.
                'restricoes' => $this->objeto($data['restricoes'] ?? null),
            ], fn ($v) => $v !== null && $v !== '' && $v !== []),
            'mensagem' => $this->mensagemDe($data),
            // PDF oficial do SICAR (caminho próprio). O job o arquiva como comprovante e tira a
            // chave do bloco; sem ele, o comprovante é a ficha nossa.
            'comprovante_bytes_base64' => $data['pdf_base64'] ?? null,
        ];
    }

    /**
     * Objeto aninhado da origem (reserva, regularidade, restrições, solo) guardado inteiro, só sem
     * chave vazia. O shape interno de cada um não está no exemplo público — inventar rótulo aqui
     * produziria linha errada no card; o presenter formata o que chegar.
     *
     * @return array<string,mixed>|null
     */
    private function objeto(mixed $bruto): ?array
    {
        if (! is_array($bruto)) {
            return null;
        }

        $limpo = array_filter($bruto, fn ($v) => $v !== null && $v !== '' && $v !== []);

        return $limpo === [] ? null : $limpo;
    }

    /**
     * Mensagem descritiva, NUNCA veredito. "Situação: Ativo" é fato do cadastro; dizer "imóvel
     * regular" seria afirmar sobre passivo ambiental que esta consulta não mede.
     */
    private function mensagemDe(array $data): string
    {
        $situacao = trim((string) ($data['situacao'] ?? ''));
        $condicao = trim((string) ($data['condicao_cadastro'] ?? ''));

        $partes = array_filter([
            $situacao !== '' ? "Situação do cadastro: {$situacao}." : null,
            $condicao !== '' ? "Condição: {$condicao}." : null,
        ]);

        return $partes === []
            ? 'Demonstrativo emitido pelo SICAR.'
            : implode(' ', $partes);
    }

    /** A ficha é o comprovante; não há relação de registros. */
    public function colunasComprovante(): array
    {
        return [];
    }

    public function fichasComprovante(array $bloco): array
    {
        $d = (array) ($bloco['dados'] ?? []);
        $ids = (array) ($bloco['identificadores'] ?? []);
        $ha = fn ($v) => is_numeric($v) ? number_format((float) $v, 2, ',', '.').' ha' : '';
        $passivo = $d['passivo_reserva_legal'] ?? null;

        $item = fn (string $rotulo, mixed $valor, array $extra = []) => ['rotulo' => $rotulo, 'valor' => is_scalar($valor) ? (string) $valor : ''] + $extra;

        return [
            [
                'titulo' => 'Cadastro no SICAR',
                'meta' => $bloco['mensagem'] ?? null,
                'itens' => [
                    $item('Número do CAR', $ids['car'] ?? '', ['mono' => true]),
                    $item('Situação do cadastro', $d['situacao'] ?? ''),
                    $item('Condição do cadastro', $d['condicao_cadastro'] ?? ''),
                    $item('Município', trim(implode('/', array_filter([(string) ($d['municipio'] ?? ''), (string) ($d['uf'] ?? '')])))),
                    $item('Área do imóvel', $ha($d['area'] ?? null)),
                    $item('Módulos fiscais', is_numeric($d['modulos_fiscais'] ?? null) ? number_format((float) $d['modulos_fiscais'], 4, ',', '.') : ''),
                    $item('Registro', $d['registro_data'] ?? ''),
                    $item('Retificação', $d['retificacao_data'] ?? ''),
                    $item('Análise', $d['analise_data'] ?? ''),
                ],
                'listas' => [],
            ],
            [
                'titulo' => 'Reserva Legal e áreas ambientais (declaradas)',
                'meta' => 'Números publicados pelo SICAR, sem soma ou derivação nossa.',
                'itens' => [
                    $item('Situação da Reserva Legal', $d['reserva_legal_situacao'] ?? ''),
                    $item('Reserva Legal mínima exigida', $ha($d['reserva_legal_minima'] ?? null)),
                    $item('Reserva Legal declarada', $ha($d['reserva_legal_declarada'] ?? null)),
                    $item('Passivo ou excedente de Reserva Legal', is_numeric($passivo)
                        ? match (true) {
                            (float) $passivo > 0 => 'Excedente de '.$ha(abs((float) $passivo)),
                            (float) $passivo < 0 => 'Passivo de '.$ha(abs((float) $passivo)),
                            default => 'Sem passivo',
                        }
                        : ''),
                    $item('APP', $ha($d['area_preservacao_permanente'] ?? null)),
                    $item('Área de uso restrito', $ha($d['area_uso_restrito'] ?? null)),
                    $item('Vegetação nativa', $ha($d['solo_area_nativa'] ?? null)),
                    $item('Servidão administrativa', $ha($d['solo_servidao_administrativa'] ?? null)),
                    $item('Sobreposição com outros imóveis', $ha($d['sobreposicao_outros_imoveis'] ?? null)),
                    $item('Sobreposição com terra indígena', $ha($d['sobreposicao_terra_indigena'] ?? null)),
                    $item('Sobreposição com unidade de conservação', $ha($d['sobreposicao_unidade_conservacao'] ?? null)),
                ],
                'listas' => [],
            ],
        ];
    }
}
