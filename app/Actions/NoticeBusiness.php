<?php

namespace App\Actions;

use App\Models\AdminLog;
use App\Models\Business;
use App\Models\BusinessNotice;
use App\Models\ProblemReport;
use App\Notifications\BusinessNoticeSent;
use App\Support\Notify;

/** A equipa do AgendaJá avisa um negócio: fica no painel do dono e vai por email/SMS. */
class NoticeBusiness
{
    public static function send(Business $business, string $level, string $body, ?ProblemReport $report = null): BusinessNotice
    {
        $notice = $business->notices()->create([
            'sent_by' => auth()->id(),
            'problem_report_id' => $report?->id,
            'level' => $level,
            'body' => trim($body),
        ]);

        // O reporte que deu origem ao aviso passa a «Em análise» (se ainda estava novo).
        if ($report && $report->status === 'new') {
            $report->forceFill(['status' => 'reviewing', 'handled_by' => auth()->id(), 'handled_at' => now()])->save();
        }

        AdminLog::record('avisou negócio ('.mb_strtolower($notice->levelLabel()).')', $business->name.' (/'.$business->slug.')', $notice->body);
        Notify::send($business->owner, new BusinessNoticeSent($notice));

        return $notice;
    }
}
