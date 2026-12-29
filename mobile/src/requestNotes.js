import { localDateTime } from './dates';

/** Everything the doctor may read. Internal notes stay under Case details, where only staff receive them. */
export function visibleNotes(request, extras) {
  const rows = extras && extras.notes ? extras.notes.filter((n) => !n.is_internal) : (request && request.notes) || [];
  return rows.map((n) => ({ id: n.id, body: n.body, meta: [n.author ? n.author.name : n.by, localDateTime(n.created_at || n.at)].filter(Boolean).join(' · ') }));
}
