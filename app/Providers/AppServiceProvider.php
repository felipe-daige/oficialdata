<?php

namespace App\Providers;

use App\Services\Consultas\Fontes\Advocacia\TjscCivelEprocFonte;
use App\View\Composers\TopbarComposer;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Tiers cujo PDF sai com marca d'água. Fonte única da regra — quem exibe plano lê `nome`,
     * quem decide permissão lê `codigo` (ver SubscriptionPlanSeeder).
     *
     * @var list<string>
     */
    public const TIERS_COM_MARCA_DAGUA = ['free', 'essencial'];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Ficha do Imóvel: no papel `ficha` (banco próprio) os relatórios saem pela API da OficialData;
        // no padrão, pelo motor deste processo. Resolvido a cada uso: o papel é config.
        $this->app->bind(\App\Services\Ficha\Motor\MotorRelatorios::class, fn ($app) => config('app.papel') === 'ficha'
            ? $app->make(\App\Services\Ficha\Motor\MotorApi::class) : $app->make(\App\Services\Ficha\Motor\MotorInterno::class));
        // Ficha: o preço das consultas de pessoa (`consultas_pessoa` das opções), lido uma vez por requisição ou job.
        $this->app->scoped('ficha.consultas_pessoa', fn ($app) => (array) ($app->make(\App\Services\Ficha\Motor\MotorRelatorios::class)->opcoes()['consultas_pessoa'] ?? []));
        // E os tribunais da busca nacional, para a página da consulta de processos.
        $this->app->scoped('ficha.consultas_pessoa_tribunais', fn ($app) => (array) ($app->make(\App\Services\Ficha\Motor\MotorRelatorios::class)->opcoes()['consultas_pessoa_tribunais'] ?? []));

        // Rede de último recurso: classe de fonte apagada com o processo de pé vira FonteAusente
        // em vez de derrubar o registro inteiro (23/11/2026, 18 min de consultas em erro).
        \App\Services\Consultas\Fontes\FonteAusente::registrarRede();

        // Uma instância por requisição/job: o memo do catálogo de ofertas evita remontá-lo a cada
        // bem do quadro de investigação (~10 s → < 1 s no quadro de 149 nós) sem vazar entre contas.
        $this->app->scoped(\App\Services\Patrimonio\OfertasPatrimonio::class);

        // SINGLETON obrigatório: o serviço carrega o buffer `$coleta`, que é o que transforma N
        // alertas de uma mesma execução em 1 e-mail. Com uma instância por injeção, quem abre a
        // janela de agrupamento (`agruparEnvios`, na varredura de processos) e quem registra o
        // alerta (`NotificadorMovimentacoes`) recebiam objetos DIFERENTES — o agrupamento não
        // acontecia e a carteira voltava a mandar um e-mail por processo, em silêncio.
        // O `recalcular` já assumia reuso de instância ("o loop de usuários do command reusa a
        // mesma instância"); isto só torna a premissa verdadeira. O buffer sempre volta a `null`
        // no `flushColeta`, inclusive em exceção (try/finally), então não vaza entre usuários.
        $this->app->singleton(\App\Services\AlertaCentralService::class);

        // SINGLETON obrigatório pelo mesmo motivo do serviço acima: o registro de custo carrega o
        // CONTEXTO da chamada (origem, lote), marcado por quem inicia a operação e lido lá na
        // ponta pelo `ProviderObservado`. Com uma instância por injeção, quem marca e quem grava
        // receberiam objetos diferentes e todo gasto entraria no ledger sem origem — justamente o
        // eixo que separa o custo da VENDA do custo da varredura horária.
        $this->app->singleton(\App\Services\Provedores\RegistroCustoProvedor::class);
        // Contagem do volume do mês memorizada só dentro da requisição/job: `scoped`, nunca
        // `singleton`, senão o worker longo cobraria pela posição de horas atrás.
        $this->app->scoped(\App\Services\Consultas\VolumeMensal::class);

        // ── Memos de request (todos medidos em 2026-08-29, abrindo o canvas da investigação 20,
        // 135 nós). Nenhum guarda dado de usuário: os três leem configuração ou estado global, e é
        // por isso que reusar a instância é seguro. `scoped` (e não `singleton`) porque o worker é
        // processo longo — o container reseta estes entre jobs, e o breaker de fontes precisa disso.

        // 104 leituras de `comercial_parametros` numa tela só: o serviço já tinha cache de
        // instância, mas cada `app()` devolvia instância NOVA e o cache nunca era reusado.
        $this->app->scoped(\App\Services\Admin\ComercialParametroService::class);

        // 28 `SUM(custo_reais)` na mesma tela: `PreviaLocalizacao` pergunta o freio de gasto uma vez
        // por nó de endereço, e o memo de `tetoAtingido()` só vale se a instância sobreviver.
        $this->app->scoped(\App\Services\Mapas\ConsumoMapasService::class);

        // 105 leituras do mapa de saúde das fontes. O memo dele é ESTÁTICO (o `FonteRegistry`
        // resolve por `app()` a cada pergunta e nem sempre passaria por aqui); este binding é o
        // reuso da instância, e `IntegracaoStatus` invalida o memo em toda escrita.
        $this->app->scoped(\App\Services\Consultas\Saude\FonteSaudeService::class);

        // ~1.000 das 1.180 queries da tela de fontes (2026-10-14): "assinatura paga?" perguntado por
        // fonte. ESTE guarda dado de usuário — e é por ser `scoped` que pode: zera entre jobs.
        $this->app->scoped(\App\Support\Consultas\AssinaturaPagaMemo::class);

        // `ConsultaProvider` é interface e NÃO tinha binding: qualquer serviço que a injetasse via
        // container estourava `Target [...] is not instantiable`. O consumo normal passa pelo
        // `ProviderResolver` (a Fonte declara `provider()` e o resolver instancia), mas a varredura
        // processual injeta o provider direto — e por isso `monitoramento:varrer-processos` falhava
        // TODA hora no scheduler desde 2026-08-01, sem varrer nem cobrar nada (29 falhas nos logs).
        //
        // O default é InfoSimples porque toda fonte PROCESSUAL é InfoSimples; a `minhareceita` só
        // serve ao cadastro grátis e nunca é alvo desta injeção. Quem precisa escolher continua
        // usando o `ProviderResolver`, que segue sendo a fonte única do mapa nome→classe.
        //
        // Resolvido pelo `ProviderResolver` (e não pela classe concreta) para a injeção também sair
        // ENVOLVIDA em `ProviderObservado`: `VarreduraProcessos` e `VigilanciaPartes` recebem o
        // provider por esta injeção, e sem isto a varredura horária PAGA — a que mais sofre com
        // tribunal fora do ar — seria a única a não alimentar o breaker.
        $this->app->bind(
            \App\Services\Consultas\Contracts\ConsultaProvider::class,
            fn () => app(\App\Services\Consultas\ProviderResolver::class)->resolver('infosimples'),
        );

        // Handlers de pendência (docs/plataforma/camada-consultas/saude-fontes.md). Feature nova que quiser reteste
        // automático implementa PendenciaHandler e entra nesta lista — o motor não conhece feature.
        $this->app->singleton(
            \App\Services\Consultas\Saude\PendenciaHandlerRegistry::class,
            fn ($app) => new \App\Services\Consultas\Saude\PendenciaHandlerRegistry([
                $app->make(\App\Services\Consultas\Saude\Handlers\ConsultaCnpjPendenciaHandler::class),
            ]),
        );

        $this->app->singleton(\App\Services\Consultas\FonteRegistry::class, fn () => new \App\Services\Consultas\FonteRegistry([
            new \App\Services\Consultas\Fontes\CadastroFonte,
            // Análise Fiscal: chave LEGADA (o raio-X tributário voltou para o cadastro grátis em
            // 2026-09-03). Continua registrada só para lote/kit antigo não virar atributo órfão.
            new \App\Services\Consultas\Fontes\AnaliseFiscalFonte,
            new \App\Services\Consultas\Fontes\CndFederalFonte,
            new \App\Services\Consultas\Fontes\CndtFonte,
            new \App\Services\Consultas\Fontes\CrfFgtsFonte,
            new \App\Services\Consultas\Fontes\CndEstadualFonte,
            new \App\Services\Consultas\Fontes\SintegraFonte,
            new \App\Services\Consultas\Fontes\CndMunicipalFonte,
            // Vertical advocacia (consulta à la carte) — docs/verticais/advocacia/certidoes.md.
            // Fora de consultas_incluidas de qualquer plano: só entram em lote via seleção avulsa.
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoStjFonte,
            // Caminho DIRETO da acima (formulário público do STJ, R$ 0). Fora da vitrine: o
            // `CaminhoDiretoResolver` troca a instância no job quando `pronta()`.
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoStjDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrfFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrfCriminalFonte,
            // Caminho DIRETO das duas acima (robô no portal do CJF, R$ 0). Não aparecem na vitrine: o
            // `CaminhoDiretoResolver` troca a instância no job quando `pronta()` e o alvo é PJ.
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrfCivelDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrfCriminalDiretaFonte,
            // Eleitoral: sem gêmea paga, entra na vitrine como fonte própria (só CPF).
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrfEleitoralFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte,
            // Acervo ELETRÔNICO (PJe) do TRT — endpoint e cobrança separados do físico acima.
            // Só TRT2/TRT7/TRT10 publicam; nos demais fica indisponível sem cobrar.
            new \App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtFonte,
            // Caminho DIRETO da acima (app de certidões do PJe + captcha de imagem comprado). Fora da
            // vitrine: o `CaminhoDiretoResolver` troca a instância no job quando `pronta()`.
            new \App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtDiretaFonte,
            // A mesma CEAT Digital com o TRT FIXO, uma por região: só a busca processual nacional
            // as consulta (fora do catálogo). Spec: docs/plataforma/api/busca-processual-nacional.md §10.
            ...array_map(fn (int $trt) => new \App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtNacionalFonte($trt), range(1, 24)),
            // Caminho DIRETO da `ceat_trt` nos TRTs cuja CEAT oficial é o próprio app do PJe.
            new \App\Services\Consultas\Fontes\Advocacia\CeatTrtDiretaFonte,
            // A mesma física com o TRT FIXO, só nos TRTs de acervo próprio: só a busca nacional as
            // consulta (fora do catálogo). Spec: docs/plataforma/api/busca-processual-nacional.md §11.
            ...array_map(fn (int $trt) => new \App\Services\Consultas\Fontes\Advocacia\CeatTrtNacionalFonte($trt), \App\Services\Consultas\Fontes\Advocacia\CeatTrtNacionalFonte::TRTS),
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoMptFonte,
            // Caminho DIRETO da acima (site da PRT + reCAPTCHA comprado). Fora da vitrine: o
            // `CaminhoDiretoResolver` troca a instância no job quando `pronta()`.
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoMptDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoMpfFonte,
            // Caminho DIRETO da acima (robô no portal do MPF, R$ 0). Fora da vitrine: o
            // `CaminhoDiretoResolver` troca a instância no job quando `pronta()`.
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoMpfDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTcuFonte,
            new \App\Services\Consultas\Fontes\Advocacia\ProtestosFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CadinNacionalFonte,
            // Bureau de crédito pela Sollos (2026-10-07): score PF #49, score PJ #88, cadastro Quod #118/#119.
            new \App\Services\Consultas\Fontes\Advocacia\CreditoScorePfFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CreditoScorePjFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CadastroQuodFonte,
            new \App\Services\Consultas\Fontes\Advocacia\QuodRestritivoAcoesFonte,
            new \App\Services\Consultas\Fontes\Veicular\ConsultaVeicularNacionalFonte,
            new \App\Services\Consultas\Fontes\Veicular\BuskarTotalFonte,
            new \App\Services\Consultas\Fontes\Veicular\RecallFonte,
            new \App\Services\Consultas\Fontes\Veicular\FipeFonte,
            new \App\Services\Consultas\Fontes\Veicular\ProprietarioAtualFonte,
            new \App\Services\Consultas\Fontes\Veicular\AgregadosFonte,
            new \App\Services\Consultas\Fontes\Veicular\SinistroFonte,
            new \App\Services\Consultas\Fontes\Veicular\RenajudVeicularFonte,
            new \App\Services\Consultas\Fontes\Veicular\RenainfFonte,
            new \App\Services\Consultas\Fontes\Veicular\GravameFonte,
            new \App\Services\Consultas\Fontes\Veicular\EnderecoTelefonePlacaFonte,
            new \App\Services\Consultas\Fontes\Veicular\RouboFurtoFonte,
            new \App\Services\Consultas\Fontes\Veicular\LeilaoScoreFonte,
            new \App\Services\Consultas\Fontes\Credito\SerasaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\RendaPresumidaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\FalenciasFonte,
            new \App\Services\Consultas\Fontes\Advocacia\ImprobidadeFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CeisFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CnepFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CguCncFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CguCncAgentePublicoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CepimFonte,
            new \App\Services\Consultas\Fontes\Advocacia\LenienciaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CeafFonte,
            new \App\Services\Consultas\Fontes\Advocacia\GarantiaSafraFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TceSpApenadosFonte,
            // Expansão pública: código pronto, mas `pronta()` exige validação/smoke por chave.
            // Enquanto não liberadas, aparecem na vitrine e no admin como "Em manutenção".
            new \App\Services\Consultas\Fontes\Advocacia\PgfnDevedoresFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TcuCnpFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TcuCniInidoneoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TcuCniInabilitadoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TcuContasIrregularesFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TcuContasIrregularesEleitoralFonte,
            new \App\Services\Consultas\Fontes\Advocacia\BcbValoresReceberFonte,
            new \App\Services\Consultas\Fontes\Advocacia\InpiMarcasTitularFonte,
            new \App\Services\Consultas\Fontes\Advocacia\ParticipacaoSocietariaFonte,
            // Pesquisa Prévia do ONR: acha imóvel pelo CPF/CNPJ. Custa emolumento por UF e vive
            // atrás da trava `rpa.onr.permitir_protocolo` — ver PesquisaPreviaBensFonte.
            new \App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte,
            new \App\Services\Consultas\Fontes\Advocacia\AmbientalDocumentoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\IbamaEmbargosFonte,
            new \App\Services\Consultas\Fontes\Advocacia\IbamaDebitosFonte,
            new \App\Services\Consultas\Fontes\Advocacia\IbamaRegularidadeFonte,
            new \App\Services\Consultas\Fontes\Advocacia\IbamaAutuacoesFonte,
            // Verticais São Paulo F7–F10: scaffolds de veredito. Contratos ainda pendentes;
            // `pronta()` exige liberação explícita por chave após smoke autorizado.
            new \App\Services\Consultas\Fontes\Advocacia\MteCertidaoDebitosFonte,
            // Caminho DIRETO da acima (eProcesso da SIT pela aba do login humano, R$ 0). Fora da
            // vitrine: o `CaminhoDiretoResolver` troca a instância no job quando `pronta()`.
            new \App\Services\Consultas\Fontes\Advocacia\MteCertidaoDebitosDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\SitTrabalhoEscravoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\PrefSpCcmFonte,
            new \App\Services\Consultas\Fontes\Advocacia\PrefSpValorReferenciaFonte,
            // Vertical rural: contratos vindos da doc PÚBLICA da InfoSimples (2026-07-28), sem
            // chamada de descoberta. Nascem gated — smoke autorizado abre cada chave.
            new \App\Services\Consultas\Fontes\Advocacia\SncrCcirFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CafirImovelFonte,
            new \App\Services\Consultas\Fontes\Advocacia\NirfImovelFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CarImovelFonte,
            new \App\Services\Consultas\Fontes\Advocacia\MapaPropriedadeFonte,
            new \App\Services\Consultas\Fontes\Advocacia\ValorImovelVendasFonte,
            new \App\Services\Consultas\Fontes\Advocacia\PrefSpDividaAtivaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\PrefSpCadinFonte,
            new \App\Services\Consultas\Fontes\Advocacia\MpSpInqueritoCivilFonte,
            new \App\Services\Consultas\Fontes\Advocacia\PgeSpDividaAtivaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\PgeSpCndtFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CarfProcessoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\ComprotProcessoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CadeProcessosFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CvmProcessoAdministrativoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CnjSeeuProcessosFonte,
            new \App\Services\Consultas\Fontes\Advocacia\OfacSancoesFonte,
            new \App\Services\Consultas\Fontes\Advocacia\OnuSancoesFonte,
            new \App\Services\Consultas\Fontes\Advocacia\UeSancoesFonte,
            new \App\Services\Consultas\Fontes\Advocacia\UkSancoesFonte,
            new \App\Services\Consultas\Fontes\Advocacia\PepCguFonte,
            new \App\Services\Consultas\Fontes\Advocacia\IcijOffshoreLeaksFonte,
            // GOV.BR (login do solicitante obrigatório) — credencial de sistema na fase de validação.
            new \App\Services\Consultas\Fontes\Advocacia\SigefParcelasFonte,
            new \App\Services\Consultas\Fontes\Advocacia\SigefDetalhesParcelaFonte,
            // Direct Data (2º provedor) — gated por consultas.directdata_ativo + token.
            new \App\Services\Consultas\Fontes\Advocacia\VinculosSocietariosFonte,
            // Veículo por CPF/CNPJ nacional: a única busca reversa vendável fora do RENAVAM.
            new \App\Services\Consultas\Fontes\Advocacia\HistoricoVeicularFonte,
            // Óbito por CPF. O par é intencional: `obito` é a triagem de R$ 0,36 (sim/não +
            // data) e `obito_parentescos` é o inventário (mesma resposta + parentescos com CPF e
            // grau). A segunda é SENSÍVEL (parente é terceiro que não é parte) e tem gate próprio.
            new \App\Services\Consultas\Fontes\Advocacia\ObitoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\ObitoParentescosFonte,
            // O degrau 3 do mesmo fato: a CERTIDÃO, com fé pública, que as duas acima não são (são
            // base revendida, sem comprovante da origem). Etapa 1 HUMANA — o portal do Registro
            // Civil tem endpoints, mas o termo de uso veda acesso fora da interface, e toda chamada
            // carrega o nosso CNPJ. Gate próprio em `crc.habilitado`, além do gate público.
            // O par da certidão, no mesmo desenho do ONR (a prévia ACHA o imóvel, a certidão
            // EMITE): esta acha o assento — cartório, livro e folha — sem emitir documento. É
            // também o que sobrou de resposta BARATA para "esta pessoa morreu?" depois da
            // descontinuação das duas da Direct Data.
            new \App\Services\Consultas\Fontes\Advocacia\ObitoRegistroFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoObitoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\SituacaoFiscalFonte,
            new \App\Services\Consultas\Fontes\Advocacia\JucespFichaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\JucespCompletaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\JucespSimplificadaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\JucespDocumentosFonte,
            new \App\Services\Consultas\Fontes\Advocacia\JucespDocumentoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\JucespNireSocioFonte,
            // Caminho DIRETO da linha acima: o MESMO portal da JUCESP, lido pelo nosso robô com o
            // certificado A1, a R$ 0,00 (a paga cobra R$ 0,28). Fica FORA da vitrine — quem escolhe
            // o caminho é o `CaminhoDiretoResolver`, não o cliente —, mas ENTRA no registry pela
            // lição do lote 553: fora dele a fonte entrega e some da tela, porque tudo que percorre
            // a lista (o presenter do detalhe entre eles) deixa de enxergá-la.
            new \App\Services\Consultas\Fontes\Advocacia\JucespNireSocioDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\AnvisaEmpresaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\PmSpLicencaBombeirosFonte,
            // Irmã pelo endereço DIGITADO do imóvel (PF e PJ), mesmo provider `bombeiros_sp`.
            new \App\Services\Consultas\Fontes\Advocacia\AvcbImovelFonte,
            // Vigilância sanitária estadual (sem credencial, mas exige município do cadastro).
            new \App\Services\Consultas\Fontes\Advocacia\SivisaSpFonte,
            // Imóvel: registro, ambiental e patrimônio da União (contratos da doc pública 2026-07-30).
            new \App\Services\Consultas\Fontes\Advocacia\CarDemonstrativoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\OnrMapaRegistroImoveisFonte,
            // Visualização de matrícula no RI Digital do ONR. Única fonte cujo custo é EMOLUMENTO
            // de cartório (R$ 22,95 em SP capital), pago da nossa conta pré-paga no portal — não é
            // crédito de API. Gated; sem crédito no portal o pedido é represado, não falhado.
            new \App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoDiretaFonte,
            // Cadeia dominial (BETA): pedido por orçamento, fora do carrinho genérico.
            new \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte,
            // Certidões por tipo do RI Digital (01/12/2026): uma instância por produto, pela tela própria.
            ...array_map(fn (string $chave) => new \App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoTipoFonte($chave),
                array_keys(\App\Support\Onr\CertidoesRiTipo::PRODUTOS)),
            // Pesquisa qualificada: só a porta da vitrine para a tela própria (04/12/2026).
            new \App\Services\Consultas\Fontes\Advocacia\RegistradoresPesquisaQualificadaFonte,
            // Pesquisa nacional, monitor registral e e-Protocolo: só a porta da vitrine para as telas próprias (04/12/2026).
            new \App\Services\Consultas\Fontes\Advocacia\PortaTelaPropriaFonte('pesquisa_previa_nacional', 'previa_nacional',
                'app.consulta.pesquisa-nacional', fn ($u) => \App\Services\Consultas\Cartorio\PesquisaNacional::habilitadaPara($u),
                'A pesquisa nacional é pedida pela tela própria, com o valor de cada estado antes da cobrança.'),
            new \App\Services\Consultas\Fontes\Advocacia\PortaTelaPropriaFonte('registradores_monitor_registral', 'monitor',
                'app.consulta.monitor-registral', fn ($u) => \App\Services\Consultas\Cartorio\MonitorRegistral::habilitadaPara($u),
                'O monitor registral é pedido pela tela própria, com o valor do cartório antes da cobrança.'),
            new \App\Services\Consultas\Fontes\Advocacia\PortaTelaPropriaFonte('registradores_eprotocolo', 'eprotocolo',
                'app.consulta.eprotocolo', fn ($u) => \App\Services\Consultas\Cartorio\EProtocolo::habilitadaPara($u),
                'O protocolo eletrônico é pedido pela tela própria, com a prenotação antes da cobrança.'),
            new \App\Services\Consultas\Fontes\Advocacia\SpuDadosImoveisFonte,
            new \App\Services\Consultas\Fontes\Advocacia\SpuCertidaoImoveisFonte,
            // Cadastro Imobiliário Brasileiro (CIB), fechado até a prova real.
            new \App\Services\Consultas\Fontes\Advocacia\CibImovelFonte,
            // Representações fiscais para fins penais (RFFP) da Receita, portal público sem captcha.
            new \App\Services\Consultas\Fontes\Advocacia\RffpRepresentacaoPenalFonte,
            // Pessoa física: cadastro/situação cadastral + quitação eleitoral. As duas fontes
            // sensíveis ficam registradas, mas `pronta()` exige flag LGPD explícita.
            new \App\Services\Consultas\Fontes\Advocacia\CadastroPfFonte,
            new \App\Services\Consultas\Fontes\Advocacia\QuitacaoEleitoralFonte,
            new \App\Services\Consultas\Fontes\Advocacia\AntecedentesPfFonte,
            new \App\Services\Consultas\Fontes\Advocacia\AntecedentesSpFonte,
            new \App\Services\Consultas\Fontes\Advocacia\MandadoPrisaoFonte,
            // Agregador privado via Telegram/Skynet. Sensível, R$ 1,00 fixo e sem fé pública.
            new \App\Services\Consultas\Fontes\Investigacao\InvestigativaCpfFonte,
            // Mesma ponte, entrada por NOME: a pergunta inversa da vitrine — em vez de partir de um
            // documento, produz um. É a venda avulsa da mesma chamada que o canvas já usa no nó
            // mascarado (`App\Services\Investigacao\BuscarCpfPorNome`), sem a lógica de máscara.
            new \App\Services\Consultas\Fontes\Investigacao\BuscaCpfPorNomeFonte,
            // As outras duas pontas soltas de um processo: o telefone (única das quatro que devolve
            // ENDEREÇO) e o e-mail (o indício mais fraco — o smoke devolveu pessoa que não era a
            // titular). Entrada por campo extra do alvo, como a placa.
            new \App\Services\Consultas\Fontes\Investigacao\TitularTelefoneFonte,
            new \App\Services\Consultas\Fontes\Investigacao\TitularEmailFonte,
            // Mesma ponte, entrada por PLACA: confirma de quem é o veículo HOJE. É o passo que
            // fecha o `historico_veicular`, cuja base anual não separa dono de ex-dono.
            new \App\Services\Consultas\Fontes\Advocacia\ConfirmacaoVeicularFonte,
            // Certidão de 2 etapas (fase 4). Registrada p/ o follow-up job resolvê-la; fica oculta
            // da tela via `consultas.fontes_pausadas` até o smoke validar comarca/modelo.
            new \App\Services\Consultas\Fontes\Advocacia\TjmsPedidoFonte,
            // TJSP: etapa 1 exige credencial do solicitante (GOV.BR/A1); a etapa 2 não. Gated
            // em advocacia.fontes_publicas_liberadas até o smoke confirmar `pais`/`finalidade`.
            new \App\Services\Consultas\Fontes\Advocacia\TjspPedidoCertidaoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspCertidaoCivelSegundoGrauFonte,
            // A52/A118 — criminal de 1º grau NO EPROC, a irmã do `pedido-civel` no mesmo portal.
            // Nasce em janela de admin: falta abrir o PDF e ler se ela responde pelo eproc ou
            // repete o SAJ da `certidao_tjsp_criminal`.
            new \App\Services\Consultas\Fontes\Advocacia\TjspCriminalEprocFonte,
            // A50/A116 — criminal de 2º grau. Não é portal nem provedor: requerimento por e-mail ao
            // DEPRO, sem custas (`RequerimentoEmailProvider`). Nasce em janela de admin.
            new \App\Services\Consultas\Fontes\Advocacia\TjspCriminalSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjscPedidoCertidaoFonte,
            ...(TjscCivelEprocFonte::liberada() ? [
                new TjscCivelEprocFonte(1),
                new TjscCivelEprocFonte(2),
            ] : []),
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3Fonte,
            // Caminho DIRETO da acima (robô no formulário do TRF3, R$ 0). Fora da vitrine: o
            // `CaminhoDiretoResolver` troca a instância no job quando `pronta()`.
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3DiretaFonte,
            // Criminal do TRF3: robô próprio, sem gêmea paga — vendida por si (2026-09-29).
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3CriminalFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3EleitoralFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CetesbLicenciamentoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CetesbAreasContaminadasFonte,
            // IE de qualquer UF pelo CCC (SVRS), atendida no Chrome logado do rpa-1. Janela fechada.
            new \App\Services\Consultas\Fontes\Advocacia\CccInscricaoEstadualFonte,
            new \App\Services\Consultas\Fontes\Advocacia\GeoSampaMelhoramentoViarioFonte,
            new \App\Services\Consultas\Fontes\Advocacia\GeoSampaTombamentoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\GeoSampaAreasContaminadasFonte,
            new \App\Services\Consultas\Fontes\Advocacia\GeoSampaGeotecnicoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\GeoSampaDesapropriacaoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\GeoSampaMetroCptmFonte,
            // 🔴 Achadas varrendo as 477 camadas do WFS em 2026-09-09 — a planilha do cliente
            // NÃO pede nenhuma das três, e a primeira é a mais grave da família: imóvel notificado
            // por função social entra em IPTU progressivo e pode ser desapropriado em títulos, e a
            // obrigação acompanha o bem. Instanciadas e exercidas antes de entrar nesta lista (erro
            // de instanciação aqui derruba a aplicação INTEIRA em 500).
            new \App\Services\Consultas\Fontes\Advocacia\GeoSampaImovelNotificadoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\GeoSampaTcaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\GeoSampaVegetacaoSignificativaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6CivelFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6CriminalFonte,
            // Caminho DIRETO das duas acima: os DOIS portais do TRF6 (PJe pelo robô + eproc por
            // HTTP), R$ 0. A revenda só consulta o PJe. Fora da vitrine: troca pelo resolver.
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6CivelDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6CriminalDiretaFonte,
            // Eleitoral do TRF6: os dois portais, sem gêmea paga — vendida por si, só CPF (2026-09-29).
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6EleitoralFonte,
            // TJMG/RUPE — a certidão ESTADUAL de Minas, que não existe em fornecedor nenhum. Roda
            // pelo contêiner de RPA e é POR COMARCA (298), não pelo estado. A criminal nasce em
            // `advocacia.fontes_sensiveis`. Provada em produção 2026-08-27 (R$ 0,00 de origem).
            //
            // 🔴 ESTA LISTA DERRUBA O BOOT INTEIRO, e custou ~6 minutos de produção em 500 no dia
            // 2026-08-27: as duas linhas abaixo foram registradas enquanto `CertidaoTjmgFonte`
            // ainda declarava `FonteDocumentoVigente, FonteNaoIdempotente` sem implementar
            // `blocoCertidao()` e `motivoSemReteste()`. `php -l` passa — o erro é de instanciação,
            // não de sintaxe — e o `FonteRegistry` é construído no BOOT, então o container de
            // serviços não monta e **a aplicação toda** responde 500, não só a fonte nova.
            //
            // Mesma classe de armadilha de `[[feedback-dependencia-nova-quebra-prod]]`. Regra:
            // fonte nova só entra aqui depois de `php -l` **E** de instanciar a classe uma vez
            // (`new X` no tinker). Religadas em 2026-08-27 com os dois métodos implementados no
            // PAI, que é quem declara os contratos.
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTjmgCivelFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTjmgCriminalFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjmgProcessosFonte,
            new \App\Services\Consultas\Fontes\Advocacia\SefazMgCadinFonte,
            new \App\Services\Consultas\Fontes\Advocacia\SefazSpCadinFonte,
            new \App\Services\Consultas\Fontes\Advocacia\SefazMgProtestoFonte,
            // SIAM/MG: processos ambientais de Minas (SEMAD/FEAM/IEF/IGAM), origem pública grátis.
            new \App\Services\Consultas\Fontes\Advocacia\SiamProcessosFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte,
            // Certidão de débitos do IMÓVEL (IPTU) pela inscrição, no Tributos Web da prefeitura.
            // Desligada até a primeira emissão real (`advocacia.fontes_publicas_liberadas`).
            new \App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte,
            // Irmã sem fé pública: IPTU em aberto e dívida ativa pela inscrição (07/12/2026).
            new \App\Services\Consultas\Fontes\Advocacia\SituacaoFiscalImovelFonte,
            new \App\Services\Consultas\Fontes\Advocacia\ImoveisIptuFonte,
            // CND estadual de MG emitida DIRETO no CDT da SEFAZ-MG, com certificado A1 por mTLS.
            // Caminho de EXECUÇÃO da `cnd_estadual`, não produto novo — quem escolhe é a UF do
            // alvo, no ProcessarConsultaJob. Instanciada e exercida antes de entrar nesta lista
            // (ver o aviso acima: erro de instanciação aqui derruba a aplicação INTEIRA em 500).
            new \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMgFonte,
            new \App\Services\Consultas\Fontes\CndEstadualPropriaFonte,
            // CND Federal emitida DIRETO no portal da Receita, por robô em nó amd64. Caminho de
            // EXECUÇÃO da `cnd_federal`, não produto novo — quem escolhe é o `CaminhoDiretoResolver`.
            //
            // 🔴 Ela FUNCIONAVA sem estar aqui, porque o resolver a instancia direto — e por isso o
            // buraco passou despercebido até o lote 553 (2026-09-04): fora do registry, a fonte é
            // invisível a tudo que percorre a lista (o presenter do detalhe entre eles), e a
            // certidão entregue não aparecia na tela. Contratos exercidos antes de entrar nesta
            // lista, como manda o aviso acima.
            new \App\Services\Consultas\Fontes\CndFederalDiretaFonte,
            // Certidão de Regularidade Fiscal de OBRA (CNO), da MESMA SPA da linha acima — rota
            // `#/home/cno`, mesmo captcha, mesmo nó amd64. Diferente da irmã, esta é PRODUTO: não
            // tem gêmea paga em provedor nenhum, então fora da vitrine ela não existe para quem
            // compra. Gated em `advocacia.fontes_publicas_liberadas` até o smoke com um CNO real.
            new \App\Services\Consultas\Fontes\CndObraFonte,
            new \App\Services\Consultas\Fontes\NirfImovelDiretaFonte,
            // CCIR do Incra por robô próprio (25/12/2026): caminho direto da `sncr_ccir`.
            new \App\Services\Consultas\Fontes\Advocacia\SncrCcirDiretaFonte,

            // As 5 certidões de DISTRIBUIÇÃO do TJSP (família `pedido-certidao` → `obter-certidao`,
            // sem GOV.BR). Gated em `advocacia.fontes_publicas_liberadas` até o smoke pago: as 5
            // aparecem na vitrine como manutenção, `pronta()` = false, zero cobrança.
            // Instanciadas antes de entrar aqui — o aviso acima vale igual: erro de instanciação
            // nesta lista derruba a aplicação INTEIRA em 500.
            // Certidão de Regularidade Florestal do IEF/MG — atendimento ASSISTIDO (a origem só
            // emite por requerimento no SEI). Instanciada e exercida antes de entrar aqui.
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoFlorestalMgFonte,
            // CERTIDÃO da CETESB (assistida, emolumento em UFESP) — irmã em natureza da florestal,
            // e diferente das duas fontes CETESB de DADO registradas acima.
            new \App\Services\Consultas\Fontes\Advocacia\CetesbCndFonte,
            // Certidão do RCPJ pela Central ONRTDPJ (A10/A75) — assistida, como a de cima.
            // Nasce SEM emolumento configurado, então `pronta()` é false e ela não vende até
            // alguém medir a tabela do cartório.
            new \App\Services\Consultas\Fontes\Advocacia\CartorioPjCertidaoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoAmbientalSvmaFonte,
            // A31 do checklist de imóvel urbano: Certidão de Auto de Multa (UNAI), pelo mesmo
            // Portal SP156 e pela mesma chave (Código de Contribuinte) da irmã acima. Nasce sem
            // preço configurado — a taxa é por página impressa —, então `pronta()` é false até
            // alguém medir a tabela. Instanciada e exercida antes de entrar nesta lista.
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoMultasUnaiFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoMpspCivelFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoMpspCriminalFonte,

            // TJES por robô próprio (nó `rpa-tjes`): origem gratuita, sem captcha, PF e PJ. A de
            // 1ª instância cobre cinco naturezas numa emissão; o 2º grau são duas certidões.
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTjesFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTjesCivel2gFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTjesCriminal2gFonte,
            new \App\Services\Consultas\Fontes\Advocacia\CertidaoTjpaCivelFonte,

            new \App\Services\Consultas\Fontes\Advocacia\TjspFalenciasFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspInventariosFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspCivelDistribuicaoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspCriminalFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspExecucaoPenalFonte,
            // As MESMAS 5, pelo SAJ lido por nós (2026-09-11). Caminho de EXECUÇÃO, não produto:
            // quem troca é o `CaminhoDiretoResolver`, no protocolo e na conferência. Registradas
            // porque o pedido de etapa 1 direta leva a chave delas e o sweep as busca aqui.
            // Instanciadas e exercidas antes de entrar nesta lista, como manda o aviso acima.
            new \App\Services\Consultas\Fontes\Advocacia\TjspFalenciasDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspInventariosDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspCivelDistribuicaoDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspCriminalDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspExecucaoPenalDiretaFonte,
            // TJMS pelo portal eproc (23/11/2026; era o SAJ): caminho de execução da `certidao_tjms`, cível.
            new \App\Services\Consultas\Fontes\Advocacia\TjmsCivelDiretaFonte,
            // TJMS, os 4 modelos que faltavam (2026-09-22). Produto NOVO: sem revenda a substituir,
            // então não entram em `CAMINHOS_DIRETOS` — mesmo desenho do TJAL.
            new \App\Services\Consultas\Fontes\Advocacia\TjmsCriminalFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjmsFalenciaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjmsCrimeMilitarFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjmsInventariosFonte,

            // 🔴 Caminho direto das TRÊS certidões do EPROC do TJSP. CONFEREM por aqui desde
            // 2026-09-18 (download HTTP público); PROTOCOLAM por aqui desde 2026-09-29 quando
            // `protocoloPronto()` fecha — trava `eproc_certidoes.protocolo_direto` + sessão gov.br
            // viva (`SessaoEprocGovbr`). Sessão caída, o `CaminhoDiretoResolver` devolve o pedido
            // à revenda e só troca o conferente da etapa 2.
            new \App\Services\Consultas\Fontes\Advocacia\TjspCivelEprocDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspCivelSegundoGrauEprocDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspCriminalEprocDiretaFonte,
            // TJAL pelo mesmo SAJ (2026-09-12). Produto NOVO: não há revenda para substituir,
            // então não entram em `CAMINHOS_DIRETOS` — são a própria chave vendida.
            new \App\Services\Consultas\Fontes\Advocacia\TjalCivelFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjalCriminalFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjalFalenciaFonte,
            // TJRS pelo portal público (2026-09-14). Produto novo, sem revenda por baixo, e sem
            // captcha: três requisições gratuitas. 🔴 A pesquisa é por NOME — ver o docblock da
            // `TjrsDistribuicaoFonteBase` antes de mexer em `params()`.
            new \App\Services\Consultas\Fontes\Advocacia\TjrsCivelFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrsFalenciaFonte,
            // As 5 restantes do mesmo formulário (2026-09-21): o `<select tipoDocumento>` tem 12
            // documentos e o CNPJ emite em 7 deles — os 7 da família "cível de 1º grau". Alvará,
            // criminal (1º e 2º grau) e cível de 2º grau recusaram para CNPJ na medição.
            new \App\Services\Consultas\Fontes\Advocacia\TjrsFamiliaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrsOrfanologicaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrsInsolvenciaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrsExecucaoPatrimonialFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrsExecucaoFiscalFonte,
            // E as 4 que SÓ saem para pessoa física (2026-09-21): alvará de folha corrida e
            // criminal de 1º grau (ambos de CONDENAÇÃO, não de distribuição) e as duas de 2º grau
            // da LC 135/2010 — que são de INELEGIBILIDADE, não a cível/criminal de 2º grau ampla.
            new \App\Services\Consultas\Fontes\Advocacia\TjrsAlvaraFolhaCorridaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrsCriminalFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrsInelegibilidadeCriminalFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrsInelegibilidadeCivelFonte,
            // TJDFT/NUCER (2026-09-15). API pública, síncrona e gratuita; emite a POSITIVA com
            // os processos listados. 🔴 Cobre só o POLO PASSIVO — ver o docblock da
            // `TjdftDistribuicaoFonteBase` antes de mexer no card ou em `params()`.
            new \App\Services\Consultas\Fontes\Advocacia\TjdftCivelFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjdftFalenciaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjdftCriminalFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjdftEspecialFonte,
            // TJRJ/CJE (2026-09-17). Robô próprio sobre o portal gratuito da Corregedoria; a
            // revenda `certidao_tjrj` segue fora do ar (`605`) e NÃO é substituída por estas —
            // são chaves próprias, não caminho direto, porque a vendida nunca entregou nada.
            // 🔴 É POR COMARCA, e o portal tem DOIS ramos com contratos diferentes: ler o
            // docblock de `TjrjDistribuicaoFonteBase` e o de `ComarcaCje` antes de tocar em
            // `params()`. Nascem em `advocacia.fontes_janela_admin` — nenhum requerimento real
            // foi protocolado ainda.
            new \App\Services\Consultas\Fontes\Advocacia\TjrjCivelDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrjFalenciaDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrjCriminalDiretaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrjFazendariaDiretaFonte,
            // TJBA pelo Portal de Certidões (2026-09-17). API pública, síncrona e gratuita, nos
            // dois graus; emite a POSITIVA com os processos listados e cobre os DOIS polos.
            // 🔴 ESTADUAL — a spec nacional dizia "por comarca" e a medição derrubou. 🔴 A cível
            // de 2º grau NÃO entra: a origem devolve 400 para todo alvo (pendência de admin).
            // Ler o docblock de `TjbaDistribuicaoFonteBase` antes de tocar em `params()`.
            new \App\Services\Consultas\Fontes\Advocacia\TjbaCivelFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjbaFalenciaFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjbaCriminalFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjbaCriminalSegundoGrauFonte,
            // Juizados Especiais: acervo PRÓPRIO (5.310 processos contra 15.423 no 1º grau, no
            // mesmo alvo e polo). 🔴 A criminal do juizado NÃO entra — a origem ignora o modelo e
            // devolve o acervo CÍVEL; ver o docblock de `TjbaJuizadoCivelFonte`.
            new \App\Services\Consultas\Fontes\Advocacia\TjbaJuizadoCivelFonte,
            // PF abre 4 que PJ não tem: inventário e interdição (1º grau), eleitoral (2º grau) e
            // a criminal do juizado — esta última só para PF, porque o ramo de PJ ignora o modelo.
            new \App\Services\Consultas\Fontes\Advocacia\TjbaInventarioFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjbaInterdicaoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjbaEleitoralSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjbaJuizadoCriminalFonte,

            // 🔴 **ORDEM IMPORTA AQUI, e vale dinheiro.** O `TribunalRouter` prefere fonte
            // `pronta()` e, entre duas prontas do mesmo tribunal+grau, devolve a registrada
            // PRIMEIRO. Esta lê o TJSP direto do e-SAJ público por R$ 0,00; a
            // `TjspPrimeiroGrauFonte` logo abaixo lê o MESMO acervo pela InfoSimples a R$ 0,20.
            // Registrada antes, a varredura sai de graça; a paga fica atrás como rede de
            // segurança, e volta a valer sozinha se esta for desligada em
            // `advocacia.fontes_publicas_liberadas`.
            //
            // Instanciada e exercida ponta a ponta antes de entrar nesta lista — o aviso acima
            // vale igual: erro de instanciação aqui derruba a aplicação INTEIRA em 500.
            new \App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte,
            // O outro acervo do MESMO portal (`cposg`), pelo mesmo motivo e com a mesma ordem: à
            // frente da `TjspSegundoGrauFonte` paga, que fica atrás como rede de segurança.
            new \App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte,
            // TJAL: aqui a família não troca origem, ABRE cobertura — Alagoas não existe no
            // catálogo da InfoSimples, então não havia como monitorar processo daqui a preço
            // nenhum. Declara `via_proxy` (Oracle, desligada: sai direto — App\Support\Egresso).
            new \App\Services\Consultas\Fontes\Advocacia\TjalEsajPrimeiroGrauFonte,
            /*
             * TJCE, TJAC e TJAM — 2026-09-02, mesmo motor e mesma natureza do TJAL: cobertura
             * NOVA, não troca de origem. Nenhum dos três existe no catálogo da InfoSimples.
             *
             * 🔴 Os três estavam VETADOS na config por medição feita só do host alemão. Pelo proxy
             * BR respondem `200` com o formulário completo e o contador de processos na mesma
             * classe CSS do TJSP (TJCE 665 · TJAC 106 · TJAM 8 na relação medida). O veto do TJAM
             * ("sem contador") vinha de uma resposta de RESULTADO ÚNICO, que no e-SAJ redireciona
             * para a ficha e legitimamente não tem contador.
             *
             * ⚠️ O "só 1º grau nos três" que ficava anotado aqui CAIU em 2026-09-02: o `503`/`404`
             * era do caminho antigo (`cposg`), e a busca de teste ia por NÚMERO num acervo que
             * responde por DOCUMENTO. Ver o bloco de 2º grau logo abaixo.
             */
            new \App\Services\Consultas\Fontes\Advocacia\TjceEsajPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjacEsajPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjamEsajPrimeiroGrauFonte,

            /*
             * 2º GRAU do mesmo motor — 2026-09-02. Acervo separado, como no TJSP.
             *
             * `DOCPARTE` num só CNPJ, via proxy BR, sem captcha: TJAM 1.857 · TJMS 783 ·
             * TJAL 456 · TJCE 431 · TJAC 10. O caminho é `cposg5` (SAJ6) e `cposgcr` no TJAM,
             * declarado em `consultas.providers.esaj.portais.*.cadernos`.
             *
             * 🔴 Instanciar AQUI, no boot, é o que faz método abstrato faltando derrubar a
             * aplicação em vez de virar 500 numa consulta qualquer — `php -l` não pega isso.
             */
            new \App\Services\Consultas\Fontes\Advocacia\TjalEsajSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjceEsajSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjacEsajSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjamEsajSegundoGrauFonte,

            /*
             * TJMS — tribunal NOVO. O veto ("`200` de 5,7 KB, indisponibilidade") era o shell
             * Next.js do portal SAJ6, servido para qualquer rota inexistente: o caminho real
             * (`cpopg5`/`cposg5`) está no menu que o próprio portal publica.
             *
             * ⚠️ O 1º grau é registrado mas nasce DESLIGADO: exige reCAPTCHA v3 e o solve não está
             * plugado no provider. `pronta()` cobra um segundo interruptor além da liberação da
             * família, para que ligar o TJMS em série com os outros não acenda uma fonte que
             * responde formulário — e formulário, para o parser, é "nada consta".
             */
            new \App\Services\Consultas\Fontes\Advocacia\TjmsEsajSegundoGrauFonte,

            /*
             * TRF6 pelo eproc — 2026-09-02. NÃO é tribunal novo: é o MESMO tribunal, lido no
             * acervo certo. No censo o eproc achou o processo que a leitura pelo PJe não achava
             * (0 de 3 para processo nativo do TRF6, contra 2 de 2 nos herdados do TRF1), e 232 de
             * 250 publicações do DJEN saem por ele.
             *
             * ⚠️ É a ÚNICA fonte do tribunal desde 2026-09-14, quando as cinco leituras pelo PJe
             * foram retiradas do projeto (decisão do Felipe: não vendemos e não usamos). Não há
             * mais queda estática atrás dela — se o eproc sair do ar, o TRF6 fica sem cobertura
             * até voltar, e isso é o desfecho pretendido.
             *
             * ⚠️ Esta é a única fonte processual com CUSTO por chamada (~R$ 0,015 de 2Captcha).
             * As e-SAJ custam R$ 0,00.
             */
            new \App\Services\Consultas\Fontes\Advocacia\Trf6EprocProcessosFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trf6EprocSegundoGrauFonte,
            // TRF2 — eproc da JFRJ, da JFES e do 2º grau (16/11/2026), nomes de campo sorteados. Desligadas
            // até a medição paga: fora de `fontes_publicas_liberadas` e com o portal em `habilitado: false`.
            new \App\Services\Consultas\Fontes\Advocacia\Trf2EprocRjPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trf2EprocEsPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trf2EprocSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjtoSprocHistoricoFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjtoEprocPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjtoEprocSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjgoCertidaoFonte('civel', 1, 'PF'),
            new \App\Services\Consultas\Fontes\Advocacia\TjgoCertidaoFonte('criminal', 1, 'PF'),
            new \App\Services\Consultas\Fontes\Advocacia\TjgoCertidaoFonte('civel', 2, 'PF'),
            new \App\Services\Consultas\Fontes\Advocacia\TjgoCertidaoFonte('criminal', 2, 'PF'),
            new \App\Services\Consultas\Fontes\Advocacia\TjgoCertidaoFonte('civel', 2, 'PJ'),
            new \App\Services\Consultas\Fontes\Advocacia\TjgoCertidaoFonte('criminal', 2, 'PJ'),
            ...array_map(
                fn (string $chave) => new \App\Services\Consultas\Fontes\Advocacia\TjgoCertidaoAssistidaFonte($chave),
                array_keys(\App\Services\Consultas\Tjgo\CertidoesAssistidas::MODALIDADES),
            ),
            new \App\Services\Consultas\Fontes\Advocacia\TjtoCertidaoFonte('civel', 1),
            new \App\Services\Consultas\Fontes\Advocacia\TjtoCertidaoFonte('criminal', 1),
            new \App\Services\Consultas\Fontes\Advocacia\TjtoCertidaoFonte('falencia', 1),
            new \App\Services\Consultas\Fontes\Advocacia\TjtoCertidaoFonte('execucao_fiscal', 1),
            new \App\Services\Consultas\Fontes\Advocacia\TjtoCertidaoFonte('geral', 1),
            new \App\Services\Consultas\Fontes\Advocacia\TjtoCertidaoFonte('tutela_curatela', 1),
            new \App\Services\Consultas\Fontes\Advocacia\TjtoCertidaoFonte('civel', 2),
            new \App\Services\Consultas\Fontes\Advocacia\TjtoCertidaoFonte('criminal', 2),
            new \App\Services\Consultas\Fontes\Advocacia\TjtoCertidaoFonte('geral', 2),

            /*
             * TJMG pelo eproc, 1º e 2º grau — 2026-09-14. Provado do IP de produção, sem proxy:
             * 1.000 processos por CNPJ em cada grau (teto declarado pelo portal), trilha inteira
             * nas fichas (64 e 135 eventos) e o prazo escrito no evento.
             *
             * ⚠️ É a ÚNICA porta de Minas: o PJe saiu do projeto no mesmo dia, e a paga
             * `tjmg_processos` lê aquele mesmo PJe. Se o eproc cair, o TJMG fica sem cobertura até
             * voltar. Custo: um captcha por consulta, como o TRF6.
             */
            new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjprScmppPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjprScmppSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjprProjudiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjprProjudiSegundoGrauFonte,
            // TJGO — Projudi "de fábrica", busca ÚNICA (1º e 2º grau juntos). Turnstile via
            // residencial. Ver docs/provedores/tjgo/projudi.md.
            new \App\Services\Consultas\Fontes\Advocacia\TjgoProjudiProcessosFonte,
            // TJGO por grau (03/12/2026): fontes de VENDA, depois da combinada, que segue a do roteador.
            new \App\Services\Consultas\Fontes\Advocacia\TjgoProjudiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjgoProjudiSegundoGrauFonte,
            // TJMT — Consulta Processual unificada (PJe 1º/2º, Apolo, Projudi), busca única, JSON
            // público sem captcha (2026-10-15). Ver docs/provedores/tjmt/consulta-processual.md.
            new \App\Services\Consultas\Fontes\Advocacia\TjmtProcessosFonte,
            // TJMT por grau (01/12/2026): fontes de VENDA, registradas depois da combinada, que segue
            // sendo a do roteador (monitoramento, vigilância, carteira OAB).
            new \App\Services\Consultas\Fontes\Advocacia\TjmtProcessosPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjmtProcessosSegundoGrauFonte,
            // TRF1 — API JSON da consulta pública do PJe 2.x (1º e 2º grau), sem captcha, partição por
            // data de autuação contra o teto de 300 (13/11/2026). Ver docs/provedores/trf1/README.md.
            // TRF1 por grau (01/12/2026); a combinada (os dois juntos) saiu do registro e a classe foi apagada em 02/12.
            new \App\Services\Consultas\Fontes\Advocacia\Trf1PjePrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trf1PjeSegundoGrauFonte,
            // TJMG — PJe 1.x só por número, 1º grau (2026-10-23): o `5…` que ainda não migrou para o
            // eproc. DEPOIS do eproc do TJMG, que segue dono do destino sem número (preço e cobertura).
            // Ver docs/provedores/tjmg/pje.md.
            new \App\Services\Consultas\Fontes\Advocacia\TjmgPjeProcessosFonte,
            // TJCE — PJe 1.x só por número, 1º e 2º grau (2026-10-23): o `3…` e o `0…` migrado do
            // e-SAJ. DEPOIS do e-SAJ do TJCE, que segue dono do destino sem número. Ver docs/provedores/tjce/pje.md.
            new \App\Services\Consultas\Fontes\Advocacia\TjcePjePrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjcePjeSegundoGrauFonte,
            // AP, MA e RO — PJe 1.x por número e por CPF/CNPJ, 1º e 2º grau (14/11/2026): único sistema
            // público desses tribunais. Portais em `consultas.providers.pje_legado.portais`.
            new \App\Services\Consultas\Fontes\Advocacia\TjapPjePrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjapPjeSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjmaPjePrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjmaPjeSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjroPjePrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjroPjeSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjpePjePrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjpePjeSegundoGrauFonte,
            // TRF5 — PJe 1.x do 2º grau por número e por CPF/CNPJ (15/11/2026); o 1º grau fica fora
            // (a origem renderiza uma linha só). Portal em `consultas.providers.pje_legado.portais.trf5`.
            new \App\Services\Consultas\Fontes\Advocacia\Trf5PjeSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trf5PjePrimeiroGrauFonte,
            // TRF3 — PJe 1.x do 1º grau por número e CPF/CNPJ (15/11/2026), pela ponte do navegador
            // honesto (Akamai). Portal em `consultas.providers.pje_legado.portais.trf3`.
            new \App\Services\Consultas\Fontes\Advocacia\Trf3PjePrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trf3PjeSegundoGrauFonte,
            // TJRN — PJe 2.x pela ponte do navegador (16/11/2026), CNPJ nos dois graus.
            new \App\Services\Consultas\Fontes\Advocacia\TjrnPjePrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrnPjeSegundoGrauFonte,
            // TJPB — PJe 1.x do 1º grau pela ponte, com o desafio do Cloudflare (16/11/2026).
            new \App\Services\Consultas\Fontes\Advocacia\TjpbPjePrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrrProjudiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjpaProcessosFonte,
            ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::instancias(),
            // TJMT — certidões online do SEC (2026-10-15): cível e criminal de 1º e 2º grau e as duas
            // para fins eleitorais, PF. Ver docs/provedores/tjmt/certidoes-sec.md.
            ...array_map(
                fn (\App\Services\Consultas\Tjmt\SecModalidade $m) => new \App\Services\Consultas\Fontes\Advocacia\TjmtCertidaoFonte($m->tipo, $m->grau),
                \App\Services\Consultas\Tjmt\SecModalidade::todas(),
            ),
            new \App\Services\Consultas\Fontes\Advocacia\TjrsEprocPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjscEprocPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrsEprocSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjscEprocSegundoGrauFonte,

            /*
             * TJRJ pelo eproc, 1º grau — 2026-09-17. Provado do IP de produção, sem proxy: 1.000
             * processos por CNPJ (teto declarado), trilha inteira na ficha e o prazo no evento.
             *
             * ⚠️ As duas pagas do TJRJ (`tjrj_processos`, `tjrj_eproc_processos`) seguem
             * registradas mais abaixo, fora de venda. Esta ganha delas no `TribunalRouter` por
             * ser a única vendável — a preferência é por venda, não por ordem de registro.
             * Custo: um Turnstile por consulta. O 2º grau sai pelo host de consulta pública
             * (`eproc2g-cp`) e exige a saída RESIDENCIAL — o balanceador recusa o datacenter.
             */
            new \App\Services\Consultas\Fontes\Advocacia\TjrjEprocPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrjEprocSegundoGrauFonte,
            // TJRJ — sistema antigo (DCP) só por número, 1º grau (2026-10-23): o acervo `0…` anterior
            // ao eproc. DEPOIS do eproc, que segue dono do destino sem número. Ver docs/provedores/tjrj/dcp.md.
            new \App\Services\Consultas\Fontes\Advocacia\TjrjDcpProcessosFonte,

            /*
             * TJDFT pela consulta pública do PJe **2.x** — 2026-09-19, e é a TERCEIRA família de
             * PJe, não mais uma instalação das outras duas: SPA Angular com API REST
             * (`/v1/processos`), busca pública por CPF/CNPJ e paginação de verdade.
             *
             * Provado por `curl` do egresso de produção — sem navegador, sem captcha e sem proxy,
             * a R$ 0,00 por consulta. Fecha a praça DF na pesquisa processual.
             *
             * ⚠️ O TRF3 roda a MESMA API e está configurado com `via_navegador`, o que o mantém
             * `pronta() === false`: lá o Akamai mata o HTTP e o teto é de 30. Registrar a fonte
             * dele agora prometeria cobertura que só saberia dar `retry`.
             */
            new \App\Services\Consultas\Fontes\Advocacia\TjdftPjePrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjdftPjeSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjmsEsajPrimeiroGrauFonte,

            /*
             * eproc de TJAC, TJMS e TJSE — 2026-10-01, gates desligados até a Fase 3
             * (docs/produtos/monitoramento-processos/eproc-expansao-2026-10.md).
             *
             * 🔴 DEPOIS das e-SAJ do mesmo tribunal, de propósito: sem número (preço da cobertura,
             * vigilância), o roteador devolve a primeira vendável — e o acervo antigo é do e-SAJ.
             * Com número, quem decide é `FonteReconheceNumero` (`5…` e migrado vão ao eproc).
             */
            new \App\Services\Consultas\Fontes\Advocacia\TjacEprocPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjacEprocSegundoGrauFonte,
            // TJPR — eproc em migração (21/11/2026): só busca por documento, sem disputar número
            // com o Projudi (prefixo do sequencial não medido).
            new \App\Services\Consultas\Fontes\Advocacia\TjprEprocPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjprEprocSegundoGrauFonte,
            /*
             * TJAL — eproc DEPOIS do e-SAJ do mesmo tribunal, pela mesma razão do TJAC: sem número,
             * o roteador devolve a primeira vendável, e em Alagoas o acervo grande ainda é o do SAJ
             * (a migração começou em 20/07/2026, unidade por unidade). Estas duas nascem fechadas
             * (403 do balanceador contra o nosso egresso, medido em 02/11/2026) e por isso não
             * disputam nada hoje — ficam registradas para que a abertura seja um gate, não um deploy.
             */
            new \App\Services\Consultas\Fontes\Advocacia\TjalEprocPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjalEprocSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjmsEprocPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjmsEprocSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjseEprocPrimeiroGrauFonte,
            // TJBA: eproc atual primeiro; SAJ é consulta histórica, fora do acompanhamento.
            new \App\Services\Consultas\Fontes\Advocacia\TjbaEprocPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjbaSajPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjbaSajSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjbaPjePrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjbaPjeSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjbaProjudiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjbaCarteiraCnpjFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjbaCarteiraFalenciasCnpjFonte,

            /*
             * TRF4 (PR/RS/SC) pela Consulta Processual Unificada — 2026-10-01. O eproc da 4ª Região
             * não busca por parte; este portal busca por CPF/CNPJ, OAB e número. Cobertura NOVA:
             * não havia fonte processual do TRF4. Ver docs/provedores/trf4/consulta.md.
             */
            new \App\Services\Consultas\Fontes\Advocacia\Trf4ProcessosPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trf4ProcessosSegundoGrauFonte,
            // TJSP eproc pelo índice da Lista de Distribuição (2026-10-02) — busca por NOME no banco,
            // R$ 0. DEPOIS das e-SAJ do TJSP: sem número, o destino segue com elas.
            new \App\Services\Consultas\Fontes\Advocacia\TjspEprocDistribuicaoFonte,
            // Por grau (02/12/2026): as de venda e as da vigilância; a combinada acima fica fora da
            // liberação, só para os resultados antigos abrirem.
            new \App\Services\Consultas\Fontes\Advocacia\TjspEprocDistribuicaoPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspEprocDistribuicaoSegundoGrauFonte,
            // TJSP eproc por CPF/CNPJ pela consulta avançada pública (01/12/2026): uma fonte por grau, só
            // documento, nunca disputa número com o e-SAJ.
            new \App\Services\Consultas\Fontes\Advocacia\TjspEprocPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspEprocSegundoGrauFonte,

            /*
             * DataJud do CNJ — o HISTÓRICO por número, que fecha a janela de 15 movimentos da
             * consulta pública do PJe (699 movimentos no processo medido, contra 15 exibidos).
             *
             * 🔴 NÃO é `FonteProcessual`, de propósito: o `TribunalRouter` só enxerga essa
             * interface, então o monitoramento nunca a escolhe. A base do CNJ tem 2 a 4 semanas de
             * atraso (170 dias no TJSP) — alertar por ela avisaria o cliente depois do prazo.
             */
            new \App\Services\Consultas\Fontes\Advocacia\DataJudHistoricoFonte,

            /*
             * Justiça do Trabalho pela API pública do `pjekz` — 2026-09-02. **22 TRTs × 2 graus**,
             * o maior salto de cobertura do produto: antes disto a Justiça do Trabalho inteira era
             * UM tribunal (TRT2), por fonte PAGA que só devolve o número.
             *
             * Contrato: `docs/produtos/monitoramento-processos/proxy-residencial-e-os-24-trts.md`.
             *
             * ⚠️ Não competem com nenhuma fonte registrada: `trt_processos` (InfoSimples) atende só
             * o `5.02` e continua atrás como queda estática, e o `TribunalRouter` prefere a
             * `pronta()`. Nos outros 21 segmentos não havia nada antes.
             *
             * ⚠️ Todas nascem APAGADAS mesmo estando liberadas: `pronta()` exige
             * `RPA_PROXY_RESIDENCIAL_ATIVO=true`, e sem IP residencial a origem devolve `403`.
             *
             * 🔴 As 44 foram INSTANCIADAS e exercidas antes de entrar aqui. O aviso no topo desta
             * lista é literal: método abstrato faltando derruba a aplicação inteira em 500, e o
             * `php -l` passa — ele só estoura na instanciação.
             */
            new \App\Services\Consultas\Fontes\Advocacia\Trt1PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt1PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt2PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt2PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt4PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt4PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt5PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt5PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt6PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt6PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt7PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt7PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt8PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt8PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt9PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt9PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt10PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt10PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt11PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt11PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt12PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt12PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt13PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt13PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt14PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt14PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt15PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt15PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt16PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt16PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt17PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt17PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt18PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt18PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt19PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt19PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt20PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt20PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt21PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt21PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt22PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt22PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt23PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt23PjeConsultaApiSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt24PjeConsultaApiPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trt24PjeConsultaApiSegundoGrauFonte,

            /*
             * PJe pelo container de RPA — 2026-09-02.
             *
             * 🔴 **CORRIGIDO em 2026-09-03.** Este bloco afirmava que no TJMG o `tjmg_processos`
             * pago e este PJe eram "sistemas diferentes e um não enxerga o outro, como `/processo`
             * e `/processo-eproc` no TJRJ". **Era falso, e nunca tinha sido medido:**
             * `pje.tjmg.jus.br/pje/ConsultaPublica` REDIRECIONA para
             * `pje-consulta-publica.tjmg.jus.br` — mesma página, mesmos 49.305 bytes, mesmo portal.
             * O duelo na mesma parte deu interseção 25 de 25, divergência ZERO.
             *
             * A analogia com o TJRJ segue valendo LÁ (`/processo` e `/processo-eproc` são mesmo
             * dois acervos) — o erro foi estendê-la a Minas sem medir. Por causa dessa frase a
             * fonte gratuita ficou fora da prateleira, e o cliente comprou por R$ 0,20 do nosso
             * caixa uma resposta com 1 ficha onde esta entrega 25.
             *
             * ⚠️ Só DOIS tribunais, e não os 8 que tinham os campos na tela: TJBA/TRF1/TRF6 estão
             * com reCAPTCHA LIGADO e TJRR/TRF5 numa versão sem `executarReCaptcha()`. Medido na
             * busca real — presença de campo no HTML não é smoke.
             */

            // Consultas processuais (lista de processos por parte). Gated em
            // advocacia.fontes_publicas_liberadas até smoke pago confirmar params/preço.
            new \App\Services\Consultas\Fontes\Advocacia\Trf2ProcessosFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TseProcessosFonte,
            new \App\Services\Consultas\Fontes\Advocacia\Trf5ProcessosFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspPrimeiroGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjspSegundoGrauFonte,
            new \App\Services\Consultas\Fontes\Advocacia\TjrjProcessosFonte,
            // Acervo eproc do TJRJ — outro sistema, outro contrato: aceita cnpj SEM exigir
            // comarca/competência, ao contrário da `/processo` bloqueada em `600`.
            new \App\Services\Consultas\Fontes\Advocacia\TjrjEprocProcessosFonte,

            // Justiça do Trabalho unificada: drill por NÚMERO, sem busca por parte. Serve ao
            // monitoramento, não ao lote à la carte — ver docblock de TrtProcessosFonte.
            new \App\Services\Consultas\Fontes\Advocacia\TrtProcessosFonte,
        ], (array) config('onr_mapa.observacoes', [])));

        $this->app->bind(
            \App\Support\Monitoramento\MonitoramentoNotifier::class,
            \App\Support\Monitoramento\AlertaCentralNotifier::class,
        );

        // Leitor da caixa de certidões (trilha e-mail 2 etapas). IMAP por padrão; `disponivel()`
        // devolve false enquanto ext-imap/creds não existirem, então a ingestão é no-op (gated).
        $this->app->bind(
            \App\Services\Consultas\Inbox\InboxReader::class,
            \App\Services\Consultas\Inbox\ImapInboxReader::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Job anterior que estourou no meio de um PDF deixa o `pcre.jit` desligado no worker; cada
        // job começa com a configuração do php.ini (ver App\Support\Pdf\ConfiguracaoDompdf).
        \Illuminate\Support\Facades\Queue::before(fn () => \App\Support\Pdf\ConfiguracaoDompdf::restaurar());

        // Mede bytes por saída paga × origem (docs/plataforma/egresso-e-proxies.md §5.3).
        \Illuminate\Support\Facades\Http::globalMiddleware(\App\Support\Egresso\ContadorBytes::middleware());

        // Força https na geração de URLs/Assets em produção (evita Mixed Content
        // quando o TLS termina no Traefik e a app recebe HTTP internamente).
        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        // ---- API pública (docs/plataforma/api/padrao-de-implementacao.md) -------------------

        // O model do Sanctum passa a ser o nosso: é onde vivem prefixo, últimos 4 e autoria.
        // Sem esta linha o `Guard` resolveria `Laravel\Sanctum\PersonalAccessToken` e as
        // colunas extras ficariam invisíveis para a autenticação.
        // ⚠️ `class_exists` porque o vendor de PROD vem da IMAGEM, e `app/` vem de bind-mount:
        // um pacote novo no composer.json chega ao código vivo ANTES de existir no vendor, e uma
        // chamada estática solta aqui derruba toda requisição em 500 até a imagem ser rebuildada.
        // Foi o que aconteceu em 2026-08-21. A guarda fica: ela custa uma checagem e transforma
        // "site inteiro fora" em "API pública indisponível até o deploy".
        if (class_exists(Sanctum::class)) {
            Sanctum::usePersonalAccessTokenModel(\App\Models\ApiToken::class);
        }

        // Consulta pública de CNPJ: 30/min por IP para visitante, SEM limite por IP para robô de
        // buscador verificado por DNS — o sitemap de empresas oferece dezenas de milhares dessas
        // páginas, e o Googlebot tomando 429 tornaria o sitemap inútil. Quem protege a origem do
        // rastreio é o orçamento de robôs no controller, não este limite.
        RateLimiter::for('consulta-publica', function (Request $request) {
            return app(\App\Support\Seo\RastreadorVerificado::class)->verificado($request)
                ? Limit::none()
                : Limit::perMinute(30)->by('consulta-publica:'.$request->ip());
        });

        // 🔴 Rate limit da API é POR TOKEN, não por IP. Dez clientes atrás do mesmo NAT
        // dividiriam um balde só, e um deles derrubaria os outros nove. O fallback por IP
        // existe só para a requisição que nem chegou a se autenticar.
        RateLimiter::for('api', function (Request $request) {
            // `user('sanctum')`, não `user()`: o guard padrão é o `web`, e ele devolveria
            // `null` em toda chamada de API — jogando todo mundo no balde por IP.
            $token = $request->user('sanctum')?->currentAccessToken();

            // 🔴 O 2º argumento do callback são os HEADERS que o `ThrottleRequests` montou
            // (`Retry-After`, `X-RateLimit-*`). Ignorá-los devolve um 429 mudo: o cliente não
            // tem como saber quando repetir, e a única saída dele é ficar martelando — o
            // oposto do que o rate limit existe para conseguir. A §Fase 5 do padrão exige o
            // `Retry-After` junto do 429.
            $recusa = fn ($request, array $headers = []) => \App\Support\Api\RespostaApi::erroTransporte(
                429,
                'Limite de requisições excedido.',
                ['Reduza a cadência e tente de novo depois do intervalo em `Retry-After`.'],
                $request,
                $headers,
            );

            $contaId = $token?->tokenable_id;
            $porConta = config('api.rate_limit.contas', [])[$contaId] ?? null;
            $limites = [
                Limit::perMinute($porConta ?? (int) config('api.rate_limit.por_minuto', 60))
                    ->by($token?->id ? 'api-token:'.$token->id : 'api-ip:'.$request->ip())
                    ->response($recusa),
            ];

            // §9.4: o balde da CONTA, por cima do do token. O tokenable é a `Account`, então o id
            // dela é a chave — 20 tokens da mesma conta dividem este balde, e não somam 20 baldes.
            if ($contaId !== null) {
                $limites[] = Limit::perMinute($porConta ?? (int) config('api.rate_limit.por_conta_minuto', 120))
                    ->by('api-conta:'.$contaId)
                    ->response($recusa);
            }

            return $limites;
        });

        // A topbar (e o bloco de ações que ela compartilha com a faixa mobile) carrega o estado
        // global: trilha, saldo, alertas e novidades. O sino saiu da sidebar em 2026-08-17, e com
        // ele a contagem — que agora nasce aqui. docs/plataforma/topbar.md
        View::composer(
            ['autenticado.partials.topbar', 'autenticado.partials.topbar-acoes'],
            TopbarComposer::class
        );

        // O layout antigo dos PDFs (`reports.layout`), que só o material comercial e o PDF da consulta
        // entregue pela API ainda estendem; os novos saem por `App\Support\Pdf\Documento`. A marca
        // d'água depende exclusivamente do tier: os de ENTRADA sempre recebem; trial e assinaturas
        // de Pro para cima recebem o documento limpo. O header executivo segue a capability.
        View::composer('reports.layout', function ($view) {
            $user = auth()->user();
            $ent = app(\App\Services\Entitlements\EntitlementService::class);
            $plan = $user !== null ? $ent->planFor($user) : null;

            // Regra comercial global: um controller/view não pode retirar a marca do tier de
            // entrada. `essencial` entrou em 2026-08-20 — o PDF é o único export universal
            // (os tabulares são capability), então ele é justamente o que sai da OficialData
            // para o cliente final do assinante; documento limpo é do Pro para cima.
            $view->with('marcaDagua', in_array($plan?->codigo, self::TIERS_COM_MARCA_DAGUA, true)
                && ! $user?->hasActiveTrial());
            if (! $view->offsetExists('pdfExecutivo')) {
                $view->with('pdfExecutivo', $user !== null && $ent->permits($user, 'pdf_executivo'));
            }
        });

        Blade::directive('brl', fn ($e) => "<?php echo \App\Support\Dinheiro::brl($e); ?>");

        ResetPassword::toMailUsing(function (object $notifiable, string $token) {
            $url = route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);

            return \App\Support\Mail\Blocos::comEtiqueta(new MailMessage, 'Segurança da conta')
                ->subject('Redefinir a senha da sua conta')
                ->greeting('Olá, '.$notifiable->name.'.')
                ->line('Recebemos um pedido para redefinir a senha da sua conta OficialData.')
                ->action('Criar uma nova senha', $url)
                ->line('O link vale por 60 minutos e só pode ser usado uma vez.')
                ->line('Se não foi você, ignore este e-mail, sua senha continua a mesma e ninguém teve acesso à conta.');
        });

        VerifyEmail::toMailUsing(function (object $notifiable, string $url) {
            $minutos = (int) config('auth.verification.expire', 60);

            return \App\Support\Mail\Blocos::comEtiqueta(new MailMessage, 'Confirmação de e-mail')
                ->subject('Confirme seu e-mail para não perder avisos')
                ->greeting('Falta um passo, '.$notifiable->name.'.')
                ->line('Confirme este endereço para garantir a entrega dos avisos que não podem se perder na sua caixa:')
                ->line(\App\Support\Mail\Blocos::destaque(
                    '<strong>·</strong> mudança de situação cadastral e certidão positiva de CNPJ que você monitora<br>'
                    .'<strong>·</strong> comprovantes de pagamento e falha de cobrança<br>'
                    .'<strong>·</strong> recuperação de senha (sem e-mail confirmado, você depende do suporte)'
                ))
                ->action('Confirmar meu e-mail', $url)
                ->line('O link vale por '.$minutos.' minutos.')
                ->line('Se você não criou conta no OficialData, ignore este e-mail.');
        });
    }
}
