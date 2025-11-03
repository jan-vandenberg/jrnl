# jrnl

A self-contained, single-file PHP journal application using SQLite and Markdown.

## Features:
* Entries stored in a local SQLite database (`jrnl.db`).
* Markdown support for writing and reading entries.
* Filtering by date, location, mood, and tags.
* Statistics view (Total entries, Streaks, etc.).

## Setup:
1. Ensure PHP and the SQLite extension are installed on your server.
2. Place `index.php` and `Parsedown.php` in a web-accessible directory.
3. The database (`jrnl.db`) will be created automatically upon first access.

## License
This project is licensed under the **GNU General Public License v3.0 (GPLv3)**.
