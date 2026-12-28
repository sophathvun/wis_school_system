<?php

namespace App\Http\Middleware;

use App\Support\WmiPermissions;
use Closure;
use Illuminate\Http\Request;

class EnsureWmiPermission
{
    public function handle(Request $request,Closure $next)
    {
        $name=str_replace('wmi-management.','',(string)$request->route()?->getName());
        $suffix=match($name){
            'awards.status'=>'settings.assign-award.update',
            'scoring.top-scorers'=>'preliminary-round.scoring.top-scorers',
            'scoring.update'=>'preliminary-round.scoring.update',
            'answer-sheets.paper'=>'preliminary-round.answer-sheets.setup',
            'answer-sheets.remove'=>'preliminary-round.answer-sheets.setup',
            'answer-sheets.preview'=>'preliminary-round.answer-sheets',
            'answer-sheets.link','answer-sheets.unlink'=>'preliminary-round.answer-sheets.print',
            'answer-sheets.key'=>'preliminary-round.answer-sheets.key',
            'answer-sheets.approve'=>'preliminary-round.answer-sheets.approve',
            'answer-sheets.issue','answer-sheets.print','answer-sheets.print-summary'=>'preliminary-round.answer-sheets.print',
            'answer-sheets.upload'=>'preliminary-round.answer-sheets.scan',
            'answer-sheets.detail','answer-sheets.image','answer-sheets.accept','answer-sheets.recheck'=>'preliminary-round.answer-sheets.verify',
            'scoring.import','scoring.template'=>'preliminary-round.scoring.update',
            'registrations.store'=>'preliminary-round.pre-registration.create',
            'registrations.update'=>'preliminary-round.pre-registration.update',
            'registrations.destroy'=>'preliminary-round.pre-registration.delete',
            'registrations.document'=>'preliminary-round.pre-registration',
            'registrations.export'=>'import-export.export-candidates','registrations.import-ids'=>'import-export.import-ids',
            'students.import','students.template'=>'import-export.import-students',
            'students.export'=>'import-export.export-students',
            'registrations.allocate'=>'settings.room-seats.assign',
            'candidate-reports'=>'preliminary-round.candidates.'.(string)$request->route('format'),
            'result-reports'=>'preliminary-round.result.'.(string)$request->route('format'),
            'registration-reports'=>'preliminary-round.pre-registration.'.(string)$request->route('format'),
            'date-time.update'=>'settings.date-time.update',
            'invigilators.save','invigilators.remove'=>'settings.invigilators.update',
            'committees.save'=>'preliminary-round.exam-committees.manage',
            'policies.save'=>'settings.schedule-policies.manage',
            'policies.transition'=>'settings.schedule-policies.'.((string)$request->route('action')==='approve'?'approve':'manage'),
            'policies.report'=>'settings.schedule-policies.'.(string)$request->route('format'),
            'committees.test-notification'=>'preliminary-round.exam-committees.approve',
            'committees.assignment-preview'=>'preliminary-round.exam-committees.approve',
            'committees.transition'=>'preliminary-round.exam-committees.'.match((string)$request->route('action')){'approve'=>'approve','issue'=>'issue',default=>'manage'},
            'committees.report'=>'preliminary-round.exam-committees.'.(string)$request->route('format'),
            'invigilators.import'=>'settings.invigilators.import',
            'invigilators.download'=>$request->boolean('sample')?'settings.invigilators':'settings.invigilators.export',
            'certificate-templates.save'=>'settings.certificate-templates.update',
            'certificate-templates.preview'=>'settings.certificate-templates',
            'certificates.export'=>'preliminary-round.certificates.'.(string)$request->route('format'),
            'certificates.candidate'=>'preliminary-round.certificates'.($request->route('format')==='preview'?'':'.'.$request->route('format')),
            'online.confirmation-contact'=>'preliminary-round.online-applications.confirm',
            'online.export'=>'preliminary-round.online-applications.'.(string)$request->route('format'),
            'online.settings'=>'settings.online-registration.update',
            'online.qr'=>'settings.online-registration',
            'online.show','online.receipt'=>'preliminary-round.online-applications',
            'online.review'=>'preliminary-round.online-applications.'.($request->input('action')==='confirm'?'confirm':($request->input('stage')==='ir'?'confirm':'payment')),
            default=>'view',
        };
        if($name==='registrations.enrollments'){
            abort_unless(WmiPermissions::current('preliminary-round.pre-registration.create')||WmiPermissions::current('preliminary-round.pre-registration.update'),403);
        }else{
            foreach(['years'=>'academic-year','centers'=>'exam-centers','schools'=>'schools','awards'=>'assign-award'] as $prefix=>$tab){
                if(str_starts_with($name,$prefix.'.'))$suffix='settings.'.$tab.'.'.match(substr($name,strlen($prefix)+1)){'store'=>'create','update','status'=>'update','destroy'=>'delete'};
            }
            if($name==='section'){
                $suffix=(string)$request->route('section');
                if($request->filled('tab')&&is_string($request->query('tab')))$suffix.='.'.$request->query('tab');
            }
            abort_unless(WmiPermissions::allows($request->user(),WmiPermissions::ROOT.'.'.$suffix),403);
        }
        return $next($request);
    }
}
