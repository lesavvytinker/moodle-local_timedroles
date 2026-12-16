# Changelog

## 0.7.0 (2026-12-16)
- New: category timed roles. Give someone an oversight role (e.g. Manager)
  for a set period across a whole category and everything in it, from the
  category's More menu. Ends automatically, with the usual notifications and
  logs.
- Teaching and learning roles (and roles based on them) can never be given at
  category level, as a category role doesn't enrol anyone. Admins choose the
  other roles allowed (default Manager and Course creator).
- New web service local_timedroles_search_users for finding people on the
  category form. It uses Moodle's own user search and visibility rules.
- Notification wording now reads naturally for categories as well as courses.

## 0.6.0 (2026-12-15)
- New: timed groups. When you set up or edit a timed role you can also pick
  groups and groupings. The user is put in them while the timed role runs and
  taken out again when it ends, so someone covering only gets the groups of
  the person they're covering, just for that period.
- Groups the user was already in are never removed. Timed memberships are
  locked on the Groups page while they run.
- Groupings follow changes: a group added to or taken out of a chosen grouping
  mid-cover is added or removed for the user too.
- Warns when the chosen role can see all groups anyway (e.g. Teacher), since
  choosing groups then won't limit what the person sees.
- New "Current groups" panel on the right of the set-up and edit forms: shows
  the chosen user's groups, their groupings, and which are timed.
- The list of timed roles shows each one's groups. Group changes are logged.
- The user picker on the set-up form now starts empty, instead of on the
  first user in the list.
- Deleting a course, role or user now also removes any timed group
  memberships still in place.

## 0.5.1 (2026-11-27)
Fixes from the plugins directory review (MMR-682):
- Security: changing or ending a timed role now checks that you are allowed
  to assign that role yourself, and that you can see that user (separate
  groups). The Edit and End now links are hidden when you can't. The same
  check now also applies when a timed role is created through the API.
- Privacy: the user picker no longer shows email addresses directly. It shows
  only the identity fields your site is set to show (Show user identity), and
  only to people allowed to see them.
- Separate groups mode is respected: teachers without access to all groups
  only see and manage people in their own groups.
- Supported versions are now Moodle 4.5 to 5.3 (all tested), and maturity is
  Beta, matching the plugins directory listing.

## 0.5.0 (2026-11-21)
- New: notification pauses. Pause someone's Moodle notifications between two
  dates (e.g. while they're on leave) so they don't come back to a full inbox.
  They keep full access to their courses, and notifications switch back on
  automatically. Uses Moodle's own "Disable notifications" setting, and puts
  it back exactly as it was afterwards.
- Users can pause their own notifications from Preferences > Pause
  notifications. Managers can pause anyone's, and see every current and
  upcoming pause under Site administration > Users > Notification pauses.
- Pauses can be edited (extend or shorten), ended early or cancelled.
- The user gets a reminder while paused, and a message when someone else
  pauses their notifications and when a pause ends. Every change is logged.

## 0.4.0 (2026-11-19)
- Edit link on each active or scheduled timed role. You can extend or shorten
  the end date (e.g. for extra leave), change the start date of a role that
  hasn't started yet, and update the reason.
- The user is told when the end date of their active role changes (can be
  switched off in the admin settings), and each change is logged with the old
  and new dates.

## 0.3.0 (2026-11-18)
- When you pick a user, their current roles show under the picker (including
  roles inherited from the category or site, and any timed roles already in
  place), so you can see what they will go back to.
- Each user's roles also show in the picker list, so you can search by role.

## 0.2.0 (2026-11-18)
- Notifications when a timed role starts and ends, and to the person who set
  it up when it expires. Each can be switched off in the admin settings.
- Log events for every change (set up, started, expired, ended early), with a
  link to the course logs from the Timed roles page.

## 0.1.0 (2026-11-18)
- First release: give an enrolled user a role in a course for a set period,
  after which it is removed and they keep their usual roles.
