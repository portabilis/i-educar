<div id="pending-transfers" style="display:none"
     data-url="{{ route('transfers.pending.index') }}"
     data-channel="{{ \Illuminate\Support\Facades\DB::getDefaultConnection() . '-notification-' . md5(auth()->id()) }}"
     data-storage-key="pending-transfers:{{ auth()->id() }}:{{ now()->year }}">
    <p>Existem alunos aguardando recebimento por transferência interna. Confirme o recebimento para iniciar a matrícula e a enturmação.</p>
    <p>A transferência permanece pendente até a criação da matrícula de entrada.</p>
    <output id="pending-transfers-summary"></output>
    <div id="pending-transfers-list"></div>
    <nav aria-label="Páginas de transferências pendentes">
        <button type="button" id="pending-transfers-previous" hidden>Anterior</button>
        <button type="button" id="pending-transfers-next" hidden>Próxima</button>
    </nav>
    <p id="pending-transfers-error" role="alert"></p>
</div>
<script src="{{ Asset::get('/vendor/legacy/Cadastro/Assets/Javascripts/TransferenciasPendentes.js') }}"></script>
