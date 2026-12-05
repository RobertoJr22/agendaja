@php($op = config('agendaja.operator'))

<x-legal-page title="Termos de utilização">
    <section>
        <h2>1. O que é o {{ config('app.name') }}</h2>
        <p>
            O {{ config('app.name') }} é uma plataforma de marcações online para pequenos negócios (barbearias, salões, clínicas e outros).
            É disponibilizado por {{ $op['name'] }} ({{ $op['address'] }}).
            Ao criar uma conta ou fazer uma marcação, aceita estes termos.
        </p>
    </section>

    <section>
        <h2>2. Quem usa a plataforma</h2>
        <ul>
            <li><strong>Negócios:</strong> criam uma conta, publicam os seus serviços, horários e regras, e gerem as marcações.</li>
            <li><strong>Clientes:</strong> marcam pela página pública do negócio, sem precisar de conta, e gerem a marcação pelo link privado que recebem.</li>
        </ul>
    </section>

    <section>
        <h2>3. O papel do {{ config('app.name') }}</h2>
        <ul>
            <li>A plataforma liga o cliente ao negócio. <strong>O serviço é prestado pelo negócio</strong>, que é o único responsável pela sua qualidade, preços e cumprimento.</li>
            <li>O {{ config('app.name') }} não recebe pagamentos. O pagamento é feito no local, diretamente ao negócio.</li>
            <li>As regras de cada negócio (antecedência, cancelamento, tolerância de atraso, multa e faltas) são definidas pelo próprio negócio e mostradas antes de confirmar a marcação.</li>
        </ul>
    </section>

    <section>
        <h2>4. Obrigações do negócio</h2>
        <ul>
            <li>Manter verdadeiros e atualizados os dados do negócio, os serviços, os preços e os horários.</li>
            <li>Respeitar as marcações confirmadas e avisar o cliente de qualquer alteração.</li>
            <li>Tratar os dados dos clientes só para gerir as marcações, de acordo com a <a href="{{ route('legal.privacy') }}">Política de privacidade</a> e a lei angolana de proteção de dados.</li>
            <li>Guardar em segurança a palavra-passe da conta.</li>
        </ul>
    </section>

    <section>
        <h2>5. Obrigações do cliente</h2>
        <ul>
            <li>Dar dados verdadeiros (nome, telefone e, se quiser, email).</li>
            <li>Comparecer à hora marcada ou cancelar dentro do prazo do negócio.</li>
            <li>Aceitar as regras do negócio, incluindo a eventual multa por atraso e o bloqueio de marcações online depois de várias faltas.</li>
        </ul>
    </section>

    <section>
        <h2>6. Utilização proibida</h2>
        <p>Não é permitido usar a plataforma para marcações falsas, envio de mensagens abusivas, recolha de dados de terceiros, nem tentar aceder a contas ou dados de outros. Podemos suspender as contas que o façam.</p>
    </section>

    <section>
        <h2>7. Disponibilidade e responsabilidade</h2>
        <p>
            Fazemos o possível para manter a plataforma disponível e os dados seguros, mas podem existir interrupções para manutenção ou por falhas técnicas.
            Na medida permitida pela lei, o {{ config('app.name') }} não responde por prejuízos resultantes de serviços prestados pelos negócios, de marcações não cumpridas ou de emails que não cheguem ao destino.
        </p>
    </section>

    <section>
        <h2>8. Encerrar a conta</h2>
        <p>O negócio pode apagar a conta a qualquer momento nas definições. Ao fazê-lo, o negócio, os serviços, as marcações e os dados dos clientes desse negócio são apagados.</p>
    </section>

    <section>
        <h2>9. Alterações e lei aplicável</h2>
        <p>
            Podemos atualizar estes termos. A data da última atualização aparece no topo desta página.
            Estes termos regem-se pela lei da República de Angola.
        </p>
    </section>

    <section>
        <h2>10. Contacto</h2>
        <p>Para qualquer questão: <a href="mailto:{{ $op['email'] }}">{{ $op['email'] }}</a>.</p>
    </section>
</x-legal-page>
