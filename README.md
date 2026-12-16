# Timed roles (local_timedroles)

Give an enrolled user an extra role in a course until a set date and time — e.g. a student acting as a
non-editing teacher for a peer-marking week, or a staff member covering a course while a trainer is on
leave. When the period ends, the extra role is removed automatically and the user keeps their usual roles.

## How it works

- **Course > More > Timed roles**: pick a user, a role, start and end times, and an optional reason.
  When you pick a user, their current roles (including inherited and existing timed roles) show under the
  picker, so you can see what they will go back to. Roles also show in the picker list and are searchable.
- Roles are assigned with the component `local_timedroles` and their own item ID. Each timed role is a
  separate role assignment, so removing it never touches the user's normal roles, even if it's the same role.
  These assignments show as locked on the Participants page, so they can't be removed by accident.
- A scheduled task (every 5 minutes) starts future-dated roles and removes expired ones.
- Only roles the current user is allowed to assign (Site admin > Users > Define roles > Allow role
  assignments) are offered.
- "Edit" changes the end date of an active or scheduled role (e.g. to extend it), or the start date of one
  that hasn't started yet. The user is told about the new end date.
- "End now" removes a timed role early.
- Implements the Privacy API.

## Category timed roles (new in 0.7.0)

For covering *oversight* roles across a whole category, for example a program manager on leave. From a
category's **More > Category timed roles** page you can give someone a role such as Manager for a set
period. Because it's given at category level, it applies to every course and sub-category inside it,
including ones added later. When it ends it's removed automatically.

**Teaching roles are never allowed here.** A role given at category level grants permissions but doesn't
enrol anyone, so a Teacher given one wouldn't appear in Participants, couldn't be put in groups and wouldn't
get assignment or forum notifications. Teacher, Non-editing teacher, Student and any custom role copied from
them are blocked at category level, both in the form and when saving. For teaching cover, use timed roles in
each course.

- A site admin chooses which roles are offered in *Site administration > Plugins > Local plugins > Timed
  roles > Roles that can be given at category level*. The default is Manager and Course creator. Teaching
  roles are left out even if ticked.
- You need *Manage timed roles* and *Assign roles* in the category, and the role must be one you may assign
  there.
- The person is found by searching. You only find people you're allowed to see; for most category managers
  that's people enrolled in courses in their categories.
- Notifications, logs, editing, ending early and privacy all work as they do for course timed roles. If an
  admin later takes a role off the list, timed roles already set up with it can still be changed or ended.

## Timed groups (new in 0.6.0)

Covering for someone usually means covering *their* groups, not the whole course. When you set up (or
edit) a timed role you can also pick groups and/or groupings:

- When the timed role starts, the user is put in those groups (every group in a chosen grouping). When it
  ends or is ended early, they are taken out again.
- Groups they were already in are left alone, before and after.
- Memberships are added with the component `local_timedroles`, so they show as locked on the Groups page
  and can't be removed by hand while the cover is running.
- If a group is added to or taken out of a chosen grouping during the cover, the user joins or leaves it.
- If two timed roles for the same person both include a group, the first one ending doesn't take them out.
- A **Current groups** panel on the right of the form shows which groups the chosen user is in right now,
  which grouping each belongs to, and which are timed (and until when). It follows the user picker, can be
  hidden with its close button, and sits under the user picker on smaller screens. Teachers limited to their
  own groups only see those groups listed.
- You need *Manage groups* (`moodle/course:managegroups`). Teachers limited to their own groups (separate
  groups, no *Access all groups*) can only pick their own groups, and no groupings.

To actually limit what the person sees, the course or activity must be in **separate groups** mode and the
role must not have *Access all groups* — e.g. use Non-editing teacher rather than Teacher. The form warns
you when the chosen role can see all groups anyway. Note the user's other roles count too: someone who is
already a Teacher in the course will still see everyone.

## Notification pauses (new in 0.5.0)

Going on leave? Pause someone's Moodle notifications between two dates so they don't come back to a full inbox.

- While paused, Moodle doesn't send them notifications by email or pop-up (forum posts, submissions, grading
  and so on). They keep full access to their courses.
- Notifications switch back on automatically at the end time.
- It works by switching on the user's own "Disable notifications" setting (in their notification preferences)
  and putting it back exactly as it was afterwards. Moodle's message system already respects that setting, so
  nothing about how messages are sent is changed. Password resets and any notifications an administrator has
  forced on still go through.
- **Users**: Preferences > Pause notifications (capability `local/timedroles:pauseown`, allowed for all
  authenticated users by default).
- **Managers**: open any user's Preferences > Pause notifications (capability `local/timedroles:pauseothers`),
  and see all current and upcoming pauses under Site administration > Users > Notification pauses.
- Pauses can be edited, ended early or cancelled. Overlapping pauses for the same person aren't allowed.
- The user sees a reminder (once per login) while paused, with a link to switch notifications back on. They're
  told when someone else pauses their notifications, and when a pause ends.
- Every change is logged (scheduled, started, changed, ended).

## Notifications (new in 0.2.0)

- The user is told when the timed role starts (including when it ends) and when it ends.
- The person who set it up is told when it expires on schedule.
- Messages go out in each recipient's own language and timezone, through Moodle's normal notification system,
  so users can manage them in their notification preferences.
- Site admins can switch each one off under Site administration > Plugins > Local plugins > Timed roles.

## Audit trail (new in 0.2.0)

Every change is logged as a standard Moodle event, so it shows in the course logs and any log store or
report that reads them:

| Event | When |
|---|---|
| Timed role set up | Someone creates a timed role (logs who, for whom, which role, until when) |
| Timed role changed | Someone edits the dates or reason (logs old and new dates) |
| Timed role started | The role is actually assigned (straight away, or by the scheduled task) |
| Timed role expired | The role is removed at its end time |
| Timed role ended early | Someone clicks "End now" (logs who) |

The Timed roles page links straight to the course logs.

See [CHANGES.md](CHANGES.md).

## Requirements

Moodle 4.5 – 5.3.

## Installation

Copy to `local/timedroles` (on Moodle 5.1 with the new layout: `public/local/timedroles`), then visit
Site administration > Notifications.

## Capability

`local/timedroles:manage` (default: editing teacher, manager), and also requires `moodle/role:assign`.

## License

Copyright 2026 Daniel Maloney. GPL v3 or later.
