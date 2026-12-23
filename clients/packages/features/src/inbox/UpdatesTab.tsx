import { useEffect } from 'react';
import { ActivityList } from '../activity/ActivityList';
import { useMarkAllRead, useNotifications } from '../activity/queries';

/** What happened to your requests and bookings. Opening the list counts as seeing it. */
export function UpdatesTab({ onOpen }: { onOpen: (url: string) => void }) {
  const q = useNotifications();
  const { mutate: markRead } = useMarkAllRead();
  const unread = q.data?.unread ?? 0;
  useEffect(() => {
    if (unread > 0) {
      const id = window.setTimeout(() => markRead(), 1500);
      return () => window.clearTimeout(id);
    }
  }, [unread, markRead]);
  return <ActivityList onOpen={onOpen} />;
}
