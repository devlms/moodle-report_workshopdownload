# Workshop submissions download (report_workshopdownload)

[![CI](https://github.com/devlms/moodle-report_workshopdownload/actions/workflows/ci.yml/badge.svg)](https://github.com/devlms/moodle-report_workshopdownload/actions/workflows/ci.yml)

Download every submission of a Moodle Workshop in one zip, with a folder per student named after them.

The Workshop activity has no "download all submissions" button. Assignment has had one for years. Teachers have asked for it in [MDL-40879](https://moodle.atlassian.net/browse/MDL-40879) since 2013 (75 votes): with 50 to 150 students they open each submission one by one to read it offline, mark it on paper or send it to a plagiarism checker. The workarounds in that issue are course backups taken apart with scripts.

## What the zip holds

```
Peer review climate essays submissions.zip
  submissions.csv
  Benali Amira - Water cycle in arid regions/
    submission.html        the text, readable offline
    files/chart.png        images used in the text
    attachments/essay.pdf  attached files, with their subfolders
  Hart Tom - Rivers and flooding/
    ...
```

- **submissions.csv**: folder, author, title, last modified (YYYY-MM-DD HH:MM, so it sorts), grade for submission out of the workshop's maximum (an override wins over the calculated grade), and how many assessments it has received (reviews allocated but not done yet are not counted). Cells that would start a spreadsheet formula (=, +, -, @) get a leading apostrophe. UTF-8 with a byte order mark so Excel shows accents.
- Folders are "Lastname Firstname - Title". Characters Windows refuses are removed, long names are cut at 100 characters, and a second folder with the same name gets " (2)".
- Example submissions are left out.

## Who can use it

Open the workshop, then **More > Download submissions**. You need `report/workshopdownload:view` (teachers, editing teachers and managers by default) and Workshop's own `mod/workshop:viewallsubmissions`.

- **Groups:** in separate groups, a teacher without "Access all groups" gets only their own group's submissions, and nothing if they are in no group. The group menu picks one group.
- **Anonymous marking:** if your role cannot see author names in that workshop (`mod/workshop:viewauthornames`), folders are "Submission 1", "Submission 2" in the order they were made, and no names appear in the pages or the spreadsheet.
- Each download is logged ("Workshop submissions downloaded"), with the number of submissions and the group.

## What it does not do (0.1)

- No assessments or feedback in the zip, only submissions and their grades.
- The zip is built when you click, on the web server. Very large workshops (several GB of attachments) can hit your server's time or disk limits.
- The text page is plain: filters (for example maths notation) are not applied.

## Install

Copy the folder to `report/workshopdownload` (on Moodle 5.1 and later: `public/report/workshopdownload`), then visit Site administration > Notifications. Moodle 4.5 to 5.3.

## Tests

PHPUnit (15 tests: folders, names, duplicates, unsafe characters, hidden names, spreadsheet formulas, groups, grades, the zip itself, the log event) and Behat (5 scenarios: download, separate groups, a teacher in no group, an empty workshop, students), with an axe accessibility check. CI runs Moodle 4.5 to 5.3 on PostgreSQL and MariaDB.

## Sponsors

<!-- sponsors:start -->
No sponsors yet. [Sponsor this plugin](https://devlms.com/sponsors/?plugin=report_workshopdownload): your name or logo, with a link to your site, goes here and on [devlms.com/sponsors](https://devlms.com/sponsors/).
<!-- sponsors:end -->

## License

GNU GPL v3 or later. Built by [DevLMS](https://devlms.com).
