{{--
    Botão para gravar uma nota de voz (até 60 s) no browser e enviá-la.
    O áudio vai para a propriedade Livewire `voice` e depois chama o método indicado com os segundos.
    Uso: <x-voice-recorder method="sendVoice" />
--}}
@props(['method' => 'sendVoice', 'max' => \App\Actions\SendBookingMessage::MAX_VOICE_SECONDS])

<div x-data="{
        recorder: null, chunks: [], seconds: 0, timer: null, state: 'idle', supported: !! (navigator.mediaDevices && window.MediaRecorder),
        async start() {
            try {
                const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                const type = ['audio/webm', 'audio/mp4', 'audio/ogg'].find(t => MediaRecorder.isTypeSupported(t)) || '';
                this.recorder = new MediaRecorder(stream, type ? { mimeType: type } : {});
                this.chunks = []; this.seconds = 0; this.state = 'recording';
                this.recorder.ondataavailable = e => e.data.size && this.chunks.push(e.data);
                this.recorder.onstop = () => { stream.getTracks().forEach(t => t.stop()); if (this.state === 'sending') this.send(); };
                this.recorder.start();
                this.timer = setInterval(() => { this.seconds++; if (this.seconds >= {{ $max }}) this.stop(true); }, 1000);
            } catch (e) { this.state = 'denied'; }
        },
        stop(send) { clearInterval(this.timer); this.state = send && this.seconds >= 1 ? 'sending' : 'idle'; this.recorder?.stop(); },
        send() {
            const mime = this.recorder.mimeType || 'audio/webm';
            const ext = mime.includes('mp4') ? 'm4a' : (mime.includes('ogg') ? 'ogg' : 'webm');
            const file = new File([new Blob(this.chunks, { type: mime })], 'voz.' + ext, { type: mime });
            $wire.upload('voice', file, () => $wire.{{ $method }}(this.seconds).then(() => this.state = 'idle'), () => this.state = 'error');
        },
        get clock() { return Math.floor(this.seconds / 60) + ':' + String(this.seconds % 60).padStart(2, '0'); },
    }" x-show="supported" x-cloak class="flex items-center gap-2">
    <template x-if="state === 'idle' || state === 'denied' || state === 'error'">
        <button type="button" x-on:click="start()" class="flex size-10 shrink-0 items-center justify-center rounded-xl border border-zinc-200 text-zinc-600 transition hover:border-brand-400 hover:text-brand-600 dark:border-zinc-700 dark:text-zinc-300" aria-label="Gravar nota de voz" title="Gravar nota de voz">
            <flux:icon.microphone variant="mini" />
        </button>
    </template>
    <template x-if="state === 'recording'">
        <div class="flex items-center gap-2 rounded-xl bg-red-50 py-1 pl-3 pr-1 text-sm font-semibold text-red-700 dark:bg-red-500/10 dark:text-red-300">
            <span class="size-2 animate-pulse rounded-full bg-red-500"></span>
            <span x-text="clock" class="tabular-nums"></span>
            <button type="button" x-on:click="stop(false)" class="rounded-lg px-2 py-1 text-xs font-medium text-zinc-500 hover:text-zinc-800">Cancelar</button>
            <button type="button" x-on:click="stop(true)" class="rounded-lg bg-red-600 px-3 py-1 text-xs text-white hover:bg-red-700">Enviar</button>
        </div>
    </template>
    <template x-if="state === 'sending'">
        <span class="flex items-center gap-2 text-sm text-zinc-500"><flux:icon.loading variant="mini" /> A enviar…</span>
    </template>
    <span x-show="state === 'denied'" class="text-xs text-red-600">Sem acesso ao microfone.</span>
    <span x-show="state === 'error'" class="text-xs text-red-600">Não foi possível enviar.</span>
</div>
