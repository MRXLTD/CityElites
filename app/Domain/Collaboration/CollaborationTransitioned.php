<?php

namespace App\Domain\Collaboration;

/**
 * Dispatched after every committed change. Notifications, push, chat event
 * cards and standing updates listen to this; controllers never call them.
 */
final class CollaborationTransitioned
{
    public function __construct(
        public readonly Collaboration $collaboration,
        public readonly CollaborationEvent $event,
    ) {}
}
