<?php

namespace App\Jobs;

use App\Models\Post;
use App\Support\Alerts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Avisa no sininho quem segue o negócio que saiu um trabalho novo.
 * Corre na fila: com muitos seguidores, o dono não fica à espera ao publicar.
 */
class NotifyPostFollowers implements ShouldQueue
{
    use Queueable;

    /** Se a publicação for apagada antes de a fila chegar aqui, não há nada a avisar. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Post $post) {}

    public function handle(): void
    {
        Alerts::sendPostToFollowers($this->post);
    }
}
