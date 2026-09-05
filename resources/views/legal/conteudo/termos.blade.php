{{--
    TEXTO dos Termos de Uso — sem chrome, sem CTA, sem breadcrumb.
    Fonte ÚNICA: incluído pela página pública (/termos) E pelo leitor em modal
    dentro do app (App\Support\DocumentoLegal). Editar aqui muda os dois de uma vez.
    Ao mudar o texto: subir `legal.terms_version` e `legal.terms_vigente_desde`
    em config/legal.php — é o bump que dispara o re-aceite de todo mundo.
--}}
<div class="space-y-6 text-sm text-gray-700 leading-relaxed">
    <div>
        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-2">1. Aceite</p>
        <p>Ao acessar o site da OficialData, seus conteúdos públicos e canais de contato, você concorda com estes termos. Caso não concorde, interrompa a navegação e o uso dos formulários e canais disponibilizados.</p>
    </div>

    <div>
        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-2">2. Finalidade do site</p>
        <p>As páginas públicas apresentam informações institucionais e comerciais sobre a OficialData, seus módulos, preços por consulta, pacotes de saldo e conteúdos educativos. O envio de dados por formulários ou canais de contato não garante contratação, agenda automática, aprovação de cadastro nem ativação imediata de serviços.</p>
    </div>

    <div>
        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-2">3. Conta e acesso</p>
        <p>Quando houver criação de conta ou acesso à plataforma, o usuário deve fornecer informações verdadeiras, atualizadas e completas, além de manter o sigilo de suas credenciais. O uso indevido, compartilhamento não autorizado ou tentativa de acesso irregular poderá resultar em bloqueio do acesso.</p>
    </div>

    <div>
        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-2">4. Conteúdo e disponibilidade</p>
        <p>A OficialData busca manter as informações atualizadas, mas pode ajustar funcionalidades, preços, disponibilidade, textos e fluxos a qualquer momento. Conteúdos de blog, landing pages e materiais educativos têm caráter informativo e não substituem avaliação jurídica, fiscal ou contábil específica.</p>
    </div>

    <div>
        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-2">5. Uso permitido</p>
        <p>Você concorda em não utilizar o site ou a plataforma para fraude, engenharia reversa, scraping abusivo, envio de conteúdo malicioso, violação de direitos de terceiros ou qualquer atividade que comprometa a segurança, disponibilidade ou integridade dos serviços.</p>
    </div>

    <div>
        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-2">6. Propriedade intelectual</p>
        <p>Marcas, textos, layouts, bases visuais, software e materiais da OficialData permanecem protegidos por legislação aplicável. Nenhum conteúdo pode ser reproduzido ou explorado comercialmente sem autorização prévia por escrito.</p>
    </div>

    <div>
        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-2">7. Contato</p>
        <p>Para dúvidas comerciais, operacionais ou jurídicas, utilize os canais oficiais: <a href="mailto:{{ \App\Support\Marca::emailContato() }}" class="hover:underline" style="color: #1e4fa0">{{ \App\Support\Marca::emailContato() }}</a> e <a href="https://wa.me/5567999844366" target="_blank" rel="noopener" class="hover:underline" style="color: #1e4fa0">(67) 99984-4366</a>.</p>
    </div>

    <div>
        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-2">8. Atualizações</p>
        <p>Estes termos podem ser revisados periodicamente. A versão publicada nesta página prevalece a partir da data de atualização. Quando o texto muda, pedimos um novo aceite dentro da plataforma antes de você continuar usando o serviço.</p>
    </div>
</div>
