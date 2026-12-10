# FredKI® Touring apps (filter_fredkitouring)

Shows apps created by FredKI® Touring directly inside any Moodle text – in a text and media area on the course page,
a page, a book chapter, a forum post or a description. No extra activity is needed.

How it works: a link to a file whose name ends in `.fredki.html` and that is stored in the same course is replaced by
the running app. The app runs in a sandbox: it has no access to Moodle, to cookies or to the page around it. Its height
adapts to the content, and a button shows it in full screen. Course backups, copies and restores take the app along,
because it is a file of the text it belongs to.

## Try it

1. Install the plugin and enable it under *Site administration > Plugins > Filters > Manage filters*.
2. Edit a text and media area (or a page) in a course, insert a link, upload a file `something.fredki.html`
   and save.
3. The course page shows the app instead of the link.

Requires Moodle 4.5 or later.
