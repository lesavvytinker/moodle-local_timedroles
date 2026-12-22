# Timed roles (local_timedroles)

Give someone a role for a set period, and let Moodle take it away again when the period ends.

Typical uses:

- A staff member covers a course, and only the trainer's groups, while the trainer is on leave.
- A student acts as a non-editing teacher for a peer-marking week.
- Someone covers a program manager across a whole category for a fortnight.

When the period ends, the role (and any timed groups) is removed automatically. The person keeps
their usual roles. Nobody has to remember to clean up.

Supports Moodle 4.5 to 5.3. Version 0.7.0, maturity Beta.

## Contents

- [Course timed roles](#course-timed-roles)
- [Timed groups](#timed-groups)
- [Category timed roles](#category-timed-roles)
- [Notification pauses](#notification-pauses)
- [Notifications](#notifications)
- [Audit trail](#audit-trail)
- [Settings](#settings)
- [Capabilities](#capabilities)
- [Installation](#installation)
- [Privacy](#privacy)
- [Support](#support)
- [Licence](#licence)

## Course timed roles

Go to **Course > More > Timed roles**.

1. Pick a person. The picker starts empty and is searchable, and shows each person's current roles.
2. Pick a role, a start and end date and time, and an optional reason.
3. Optionally pick groups or groupings (see [Timed groups](#timed-groups)).
4. Select **Assign timed role**.

While you choose, two panels show what the person already has:

- **Current roles**, under the picker: their roles in the course, including roles inherited from a
  category and other timed roles. This is what they'll go back to.
- **Current groups**, on the right of the page: the groups they're in, which grouping each belongs to,
  and which are timed and until when. On smaller screens it sits under the picker. Close it with its ×.

Below the form, a table lists every timed role in the course. **Edit** changes the end date of an
active or scheduled role (for example to extend it), the start date of one that hasn't started, and its
groups. **End now** removes it early. The page links straight to the course logs.

How it stays safe:

- Each timed role is its own role assignment, made by the plugin. Ending it never touches the person's
  normal roles, even when they already hold the same role.
- Timed assignments show as locked on the Participants page, so nobody removes them by accident.
- You can only give roles you're already allowed to assign (Site administration > Users > Define roles >
  Allow role assignments).
- A scheduled task runs every 5 minutes to start future-dated roles and end expired ones, so cron must
  be running.

## Timed groups

Covering for someone usually means covering *their* groups, not the whole course. When you set up or
edit a course timed role, you can also pick groups and groupings.

- When the timed role starts, the person is added to those groups (every group in a chosen grouping).
  When it ends, or is ended early, they're taken out again.
- Groups they were already in are left alone, before and after.
- Timed memberships are locked on the Groups page while they run.
- If a group is added to or taken out of a chosen grouping during the cover, the person joins or leaves
  it too. If the grouping is deleted, they leave the groups they only had through it.
- If two timed roles for the same person include the same group, the first one ending doesn't take them
  out.
- You need *Manage groups* (`moodle/course:managegroups`). A teacher limited to their own groups
  (separate groups mode, no *Access all groups*) can only pick their own groups, and no groupings.

**To actually limit what the person sees**, the course or activity must use separate groups mode, and
the role must not have *Access all groups*. Use Non-editing teacher rather than Teacher. The form warns
you when the chosen role can see all groups anyway. The person's other roles count too: someone who is
already a Teacher in the course will still see everyone.

## Category timed roles

For covering **oversight** roles, such as a program manager on leave. On a category's page, open
**Category timed roles** (in the category tabs, or the More menu).

- Give someone a role such as Manager for a set period. Because it's given at category level, it
  applies to every course and sub-category inside, including ones added later.
- Find the person by typing at least two letters of their name. The search uses Moodle's own user
  search, so you only find people you're allowed to see. For most category managers, that's people
  enrolled in courses in their categories.
- Editing, ending early, notifications and logs work the same as in courses.

**Teaching roles are never allowed at category level.** A category role gives permissions but doesn't
enrol anyone. A Teacher given one wouldn't appear in Participants, couldn't be put in groups, and
wouldn't get assignment or forum notifications. So Teacher, Non-editing teacher, Student and any role
copied from them are blocked, both in the form and when saving, even if an admin ticks them in the
settings. For teaching cover, use course timed roles.

Admins choose the other roles allowed in the settings (default: Manager and Course creator). If a role
is later taken off that list, timed roles already given with it can still be edited or ended.

## Notification pauses

Going on leave? Pause someone's Moodle notifications between two dates so they don't come back to a
full inbox.

- While paused, Moodle doesn't send them notifications by email or pop-up (forum posts, submissions,
  grading and so on). They keep full access to their courses.
- Notifications switch back on automatically at the end time.
- It works by switching on the person's own "Disable notifications" setting, and putting it back exactly
  as it was afterwards. Moodle's message system already respects that setting, so nothing about how
  messages are sent is changed. Password resets, and notifications an admin has forced on, still go
  through.
- **For yourself:** Preferences > Pause notifications.
- **For others (managers):** open the person's Preferences > Pause notifications. All current and
  upcoming pauses are listed under Site administration > Users > Notification pauses.
- Pauses can be edited, ended early or cancelled. Overlapping pauses for the same person aren't allowed.
- While paused, the person sees a reminder once per login, with a link to switch notifications back on.
  They're told when someone else pauses their notifications, and when a pause ends.

## Notifications

- The person is told when their timed role starts (including when it ends), when its end date changes,
  and when it ends.
- Whoever set it up is told when it expires on schedule.
- Messages go out in each recipient's own language and timezone, through Moodle's normal notification
  system, so people can manage them in their notification preferences.
- Admins can switch each message off in the settings.

## Audit trail

Every change is a standard Moodle log event, so it shows in the course (or category) logs and in any log
store or report that reads them.

| Event | When |
|---|---|
| Timed role set up | Someone creates a timed role (logs who, for whom, which role, until when) |
| Timed role changed | Someone edits the dates, reason or groups (logs old and new dates) |
| Timed role started | The role is actually given (straight away, or by the scheduled task) |
| Timed role expired | The role is removed at its end time |
| Timed role ended early | Someone selects End now (logs who) |

Notification pauses are logged too: scheduled, started, changed and ended.

## Settings

Site administration > Plugins > Local plugins > Timed roles.

| Setting | Default | What it does |
|---|---|---|
| Notify the user when the role starts | On | Message when a timed role is given |
| Notify the user when the role ends | On | Message when it expires or is ended early |
| Notify the user when the end date changes | On | Message when an active role is extended or shortened |
| Notify users about notification pauses | On | Message when someone else pauses their notifications, and when a pause ends |
| Notify the person who set it up | On | Message to the assigner when a role expires on schedule |
| Roles that can be given at category level | Manager, Course creator | Which roles appear on Category timed roles. Teaching roles are never offered, even if ticked |

## Capabilities

| Capability | Default | Used for |
|---|---|---|
| `local/timedroles:manage` | Teacher, Manager | Setting up, editing and ending timed roles in a course or category. Also needs `moodle/role:assign` there |
| `local/timedroles:pauseown` | Authenticated user | Pausing your own notifications |
| `local/timedroles:pauseothers` | Manager | Pausing other people's notifications |

Timed groups also need `moodle/course:managegroups` in the course.

## Installation

1. Download the zip, then go to Site administration > Plugins > Install plugins and upload it. Or unzip
   it into `local/timedroles` (on Moodle 5.1 and later with the new layout, `public/local/timedroles`).
2. Visit Site administration > Notifications to finish the install or upgrade.
3. Optional: review the [settings](#settings).

## Privacy

Implements the Moodle Privacy API. The plugin stores who holds each timed role, who set it up, its dates,
reason and groups, and each notification pause's dates. All of it can be exported and deleted with
Moodle's standard privacy tools. Nothing leaves your site.

The web service `local_timedroles_search_users` is used only by the category form's person picker. It
returns names and the identity fields the current user is allowed to see.

## Support

Report bugs and suggest features in the
[issue tracker](https://github.com/lesavvytinker/moodle-local_timedroles/issues). Pull requests are
welcome. See [CHANGES.md](CHANGES.md) for what changed in each version.

## Licence

Copyright 2026 Daniel Maloney. GNU GPL v3 or later. See [LICENSE](LICENSE).
