<?php

namespace App\Support;

use App\Domain\Membership\MembershipRequest;
use App\Domain\Ops\ErrorReport;
use App\Domain\SupportDesk\AdminInbox;
use App\Domain\Trust\Reports;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Where everything in the admin stands: by what an admin wants to do, not by
 * table. A page of several parts has one place in the menu and tabs of its own.
 */
final class AdminMenu
{
    /** heading => list of [title, icon, tabs: [title, route, routes that belong to it, count]] */
    private const MENU = [
        'Overview' => [
            ['Dashboard', 'layout-dashboard', [['Dashboard', 'admin.dashboard', []]]],
            ['Statistics', 'chart-bar', [['Statistics', 'admin.statistics.index', []]]],
        ],
        'Club' => [
            ['Requests', 'user-check', [['Requests', 'admin.membership.index', ['admin.membership.*'], 'requests']]],
            ['Members', 'users', [['Members', 'admin.users.index', ['admin.users.*']], ['Cancelled cards', 'admin.cancelled.index', []]]],
            ['Invitations', 'mail-opened', [['Invitations', 'admin.invitations.index', ['admin.invitations.*']]]],
            ['Bookings', 'calendar-event', [['Bookings', 'admin.collaborations.index', ['admin.collaborations.*']]]],
        ],
        'Care' => [
            ['Inbox', 'inbox', [['Inbox', 'admin.inbox.index', ['admin.support.*', 'admin.contact.*'], 'inbox']]],
            ['Reports', 'flag', [['Reports', 'admin.reports.index', ['admin.reports.*'], 'reports']]],
            ['Announcements', 'speakerphone', [['Announcements', 'admin.announcements.index', []]]],
        ],
        'Money' => [
            ['Subscriptions', 'credit-card', [['Subscriptions', 'admin.subscriptions.index', ['admin.subscriptions.*'], 'failing']]],
            ['Payments', 'receipt', [['Payments', 'admin.payments.index', ['admin.payments.*']]]],
            ['Plans', 'tags', [['Plans', 'admin.plans.index', []], ['Discounts', 'admin.plans.discounts', []], ['Free months', 'admin.plans.free', []], ['Stripe', 'admin.plans.stripe', []]]],
        ],
        'System' => [
            ['Settings', 'settings', [['Settings', 'admin.settings.index', ['admin.settings.*']]]],
            ['Texts', 'file-text', [['Texts', 'admin.texts.index', ['admin.texts.*']]]],
            ['Health', 'heartbeat', [['Jobs and services', 'admin.health.index', []], ['Errors', 'admin.errors.index', ['admin.errors.*'], 'errors'], ['Log', 'admin.log.index', []]]],
            ['Changelog', 'history', [['Changelog', 'admin.changelog.index', []]]],
        ],
    ];

    /**
     * What this admin's role opens.
     *
     * @return array<string, list<array{title: string, icon: string, url: string, active: bool, count: int, tabs: list<array{title: string, url: string, active: bool, count: int}>}>>
     */
    public static function for(User $admin, Request $request): array
    {
        $counts = self::counts($admin);
        $menu = [];
        foreach (self::MENU as $heading => $entries) {
            foreach ($entries as [$title, $icon, $tabs]) {
                $open = [];
                foreach ($tabs as $tab) {
                    if (AdminRoles::allows($admin, $tab[1])) {
                        $open[] = ['title' => $tab[0], 'url' => route($tab[1]), 'active' => $request->routeIs($tab[1], ...$tab[2]), 'count' => $counts[$tab[3] ?? ''] ?? 0];
                    }
                }
                if ($open !== []) {
                    $menu[$heading][] = ['title' => $title, 'icon' => $icon, 'url' => $open[0]['url'], 'active' => in_array(true, array_column($open, 'active'), true), 'count' => array_sum(array_column($open, 'count')), 'tabs' => $open];
                }
            }
        }

        return $menu;
    }

    /** What waits, as the red numbers and the bell say it. @return array<string, int> */
    public static function counts(User $admin): array
    {
        $owner = $admin->adminRole() === 'owner';

        return [
            'requests' => MembershipRequest::query()->where('status', 'pending')->count(),
            'inbox' => AdminInbox::waiting(),
            'reports' => Reports::openCount(),
            'failing' => \App\Domain\Billing\Subscription::query()->whereIn('status', ['past_due', 'unpaid'])->count(),
            'errors' => $owner ? ErrorReport::query()->whereNull('resolved_at')->count() : 0,
        ];
    }

    /** The bell's lines. @param array<string, int> $counts @return list<array{n: int, words: string, icon: string, url: string}> */
    public static function waiting(array $counts): array
    {
        $lines = [
            'requests' => ['request to join', 'requests to join', 'user-check', 'admin.membership.index'],
            'inbox' => ['message to answer', 'messages to answer', 'inbox', 'admin.inbox.index'],
            'reports' => ['report to decide', 'reports to decide', 'flag', 'admin.reports.index'],
            'failing' => ['payment that failed', 'payments that failed', 'credit-card', 'admin.subscriptions.index'],
            'errors' => ['new error', 'new errors', 'bug', 'admin.errors.index'],
        ];
        $waiting = [];
        foreach ($lines as $key => [$one, $many, $icon, $route]) {
            if (($n = $counts[$key] ?? 0) > 0) {
                $waiting[] = ['n' => $n, 'words' => $n === 1 ? $one : $many, 'icon' => $icon, 'url' => route($route)];
            }
        }

        return $waiting;
    }
}
