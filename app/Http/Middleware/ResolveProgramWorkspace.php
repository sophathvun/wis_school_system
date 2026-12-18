<?php

namespace App\Http\Middleware;

use App\Support\ProgramWorkspace;
use Closure;
use Illuminate\Http\Request;

class ResolveProgramWorkspace
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->routeIs('wmi-public.*','app.*', 'staff-card.*', 'student-id-card.public*', 'gep.id-cards.public', 'g9-certificate.verify', 'gep-certificate.verify', 'k3-certificate.verify', 'g12-certificate.verify', 'placement-test.*')) return $next($request);
        if (!$request->user()) return $next($request);
        $selected=ProgramWorkspace::selected($request->user());
        $request->attributes->set('active_program', $selected);
        if ($request->is('program-workspace/switch', 'logout', 'profile', 'profile/*',
            'notifications', 'notifications/*', 'communication/*', 'push/*', 'help', 'help/*', 'feedback',
            'photo-editor', 'photo-editor/*', 'photos/size',
            'settings/notifications', 'settings/notifications/*', 'settings/feedback',
            'login', 'login/*', 'forgot-password', 'reset-password', 'reset-password/*',
            'app/*', 'staff-card/*', 'student-card/*', 'certificates/*', 'placement-test/*',
            'settings/users', 'settings/users/*', 'settings/roles', 'settings/roles/*',
            'settings/school-info', 'school-info/*',
            'settings/access', 'settings/access/*', 'settings/departments', 'settings/departments/*', 'settings/positions', 'settings/positions/*')) {
            return $next($request);
        }
        abort_unless($selected, 403, 'You do not have access to a program workspace.');
        if ($request->is('student-discipline','student-discipline/*')) return $next($request);
        // Another tab may have changed the shared session after this menu was rendered.
        // Only an HTML page navigation can activate its authorized destination workspace;
        // background requests and form submissions must still match the selected workspace.
        $pageNavigation = $request->isMethod('get') && !$request->expectsJson() && !$request->ajax()
            && ($request->header('Sec-Fetch-Dest') === 'document' || str_contains($request->header('Accept', ''), 'text/html'));
        if ($pageNavigation && !$request->is('/', 'dashboard')) {
            $destination = $request->is('gep', 'gep/*') ? 'gep' : 'wis';
            if ($destination !== $selected && isset(ProgramWorkspace::available($request->user())[$destination])) {
                $selected = $destination;
                $request->session()->put('selected_program', $selected);
                $request->attributes->set('active_program', $selected);
            }
        }
        if ($request->is('gep', 'gep/*')) {
            abort_unless($selected==='gep' && isset(ProgramWorkspace::available($request->user())['gep']),403,'Switch to an authorized GEP workspace first.');
        } elseif ($selected==='gep') {
            if ($request->is('/', 'dashboard') && $request->isMethod('get') && !$request->expectsJson()) return redirect()->route('gep.dashboard');
            abort(403, 'This page belongs to WIS. Switch to an authorized WIS workspace first.');
        }
        return $next($request);
    }
}
