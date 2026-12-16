# Changes

## 2.3.16 (2026-12-16)

- Fix: creating an agent in FredKI® Setup failed with "Model parameters: Expected a dictionary of items but got type
  list". The model parameters are now sent as an object.

## 2.3.15 (2026-12-16)

- Images are read only by an agent in FredKI® ("FredKI® agent that reads images", e.g. "FredKI Bildleser"). The own
  address, API key and name of an image model are gone; their stored values are deleted on update. One way that is
  tested, encrypted over the FredKI® connection, and needs no extra ports in Moodle.

## 2.3.14 (2026-12-16)

- Image understanding through FredKI®: new setting "FredKI® agent that reads images". Instead of an own address of an
  image model, an agent in FredKI® that can read images (like the one used in FredKI® Chat) reads the image. The image
  goes to FredKI® over its usual connection. Needs FredKI® Chat (local_fredkichat).
- If an image could not be read, administrators now see the reason (e.g. "The URL is blocked." when Moodle does not
  allow the port, or "HTTP 404").
- An address of the image model without a path gets "/v1/chat/completions" (Ollama, vLLM) instead of
  "/chat/completions".

## 2.3.13 (2026-12-16)

- Fix: changes to workflow agents (knowledge bases, role prompt, model, chat history, opening message) sent the
  workflow back with empty objects turned into empty lists (`{}` became `[]`, e.g. the properties of connections).
  FredKI® then refused to publish the agent ("'list' object has no attribute 'get'"). Workflows are now changed
  exactly as FredKI® sent them, and workflows broken this way are repaired with the next change made here.

## 2.3.12 (2026-12-16)

- Image understanding: an image attached or pasted in the chat (e.g. a screenshot of an error message or a setting)
  is read once by a model that understands images, e.g. Ministral 3 Vision on an own server. FredKI® gets the visible
  text and a short description with the instructions and can answer questions about the image. New settings
  "Image understanding" (address, API key and name of the image model); without an address nothing changes. The
  image is sent to this model only, never to FredKI® itself.

## 2.3.11 (2026-12-16)

- Workflow agents can now be configured in "FredKI® Setup" as well: role prompt, AI model and chat history of their
  AI chat node and the opening message of the start node. If a workflow has several AI chat nodes, FredKI® asks which
  one is meant. "Show the settings of agent X" lists the AI chat nodes with their model and role prompt. Each change
  can be undone with one click.

## 2.3.10 (2026-12-16)

- Fix: linking or unlinking knowledge bases of a workflow agent failed on newer FredKI® versions with "HTTP 400 Default
  model setting: Expected a dictionary of items but got type list". The default model setting is now always sent as
  an object.

## 2.3.9 (2026-12-16)

- Images can be pasted into the chat with Ctrl+V (e.g. a screenshot or an image copied in the browser). They are
  attached like an image chosen with the paper clip. Copied text keeps its normal paste.

## 2.3.8 (2026-12-16)

- Fix: a new book or glossary is created without contents when the user asks for it ("ohne Inhalte", "leer",
  "empty"). Before, Moodle completed such a plan with contents written from a document that was still attached from an
  earlier instruction, and the word "Buch" alone already counted as a request for chapters. An attached document is
  now only used for a book or glossary when the instruction asks for contents from it.

## 2.3.7 (2026-12-16)

- The chat switches to the right area by itself: if an instruction belongs to another area the user may work in
  (e.g. "put the agent into this course" in FredKI® Setup, or a site setting in the course chat), FredKI® hands it
  over, the tabs switch to that area, and the instruction is answered there. FredKI® no longer tells the user to
  switch herself or claims that something is done when it needs another area.

## 2.3.6 (2026-12-16)

- Fix: changes in FredKI® (link or unlink knowledge bases, change or publish agents, API key access) arrived without
  their data, because Moodle's curl::put() replaces the data. Publishing failed with "publish_name is required", and
  knowledge bases were not linked. FredKI® Commander now sends the data itself.
- course_data_status lists the names of the documents that were transferred into the knowledge base successfully
  ("What is in the knowledge base of this course?").
- Tests: the automatic tests now install mod_fredkicourseimport, so the course data tests really run.

## 2.3.5 (2026-12-14)

- The area for setting up FredKI® is now called "FredKI® Setup" (was "FredKI® Agent"), so it is not mixed up with
  the blocks "FredKI® The Agent", "Flex Agent" and "Team Agents".

## 2.3.4 (2026-12-14)

- add_block finds blocks also by the name shown in Moodle or a short form ("Flex Agent", "FlexAgent" ->
  fredkiflexagent). If no single block matches, FredKI® gets the list of installed blocks and chooses again.

## 2.3.3 (2026-12-14)

- New agents created by FredKI® Commander get "Zugriff über Backend-API" (API key access) switched on right away,
  so they can be used from Moodle with a key created later in FredKI® (FredKI® 3 switches it off for new agents).

## 2.3.2 (2026-12-14)

- FredKI® 3: agents answer API keys only if "API key access" is switched on, and the update switched it off for all
  existing agents. FredKI® Commander now says so clearly when its own agent refuses the key.
- New tool fredki_api_access in the FredKI® chat: switch API key access on (or off) for one agent or for all agents
  of the area; can be undone. fredki_overview shows "api_key_access" for every agent.
- Error messages of FredKI® are shown readably (in English) instead of escaped JSON.

## 2.3.1 (2026-12-14)

- "Check connection" stays usable after a check (it stayed disabled).
- Models are read from the same list FredKI® uses for agents (own and shared models). If AI models, embedding
  models or folders are missing, the check says that the service account may lack rights in FredKI®.

## 2.3.0 (2026-12-14)

- Transfer course contents into FredKI® on request, with the activity "FredKI® course data"
  (mod_fredkicourseimport, if installed):
  - FredKI® chat (administrators, managers): "Transfer this course into a new knowledge base" creates the knowledge
    base, gives the course the activity with this knowledge base (hidden from participants) and starts the transfer
    in the background. Undo deletes the activity, which also removes its contents from FredKI®.
  - Course chat (trainers): "Update the knowledge base of this course" starts the transfer again, but only into the
    knowledge base the course was given. Trainers cannot choose or create knowledge bases.
  - New read tool course_data_status: knowledge base of a course, documents in FredKI®, waiting, errors, last result.
- The activity logs in with the service account; the login is kept for the main administrator, never for the trainer.
- The FredKI® chat knows the course it was opened in ("this course").

## 2.2.3 (2026-12-14)

- Broken JSON from the AI model (e.g. a missing quote) is no longer shown as raw text: FredKI® is asked once more,
  and if the answer is still broken, only the readable reply is shown.

## 2.2.2 (2026-12-14)

- The text in the middle of an empty chat follows the area that is switched on: "This course", "Website" or
  "FredKI® Agent" each say what can be set up there.

## 2.2.1 (2026-12-14)

- Settings of the FredKI® chat: new button "Check connection". It logs in with the address and account entered
  (also before saving) and fills lists to choose the area (folder) and the models. Folders that exist only under
  knowledge bases or only under agents are marked. With saved access data the lists are filled right away.

## 2.2.0 (2026-12-14)

- New area "FredKI® Agent" next to "This course" and "Website": set up FredKI® itself by instruction. Create
  knowledge bases and agents, connect knowledge bases with agents, change name, description, role prompt, opening
  message, model and history of an agent, and create API keys for the FredKI® plugins.
- Moodle looks up the agents and knowledge bases (and which agent uses which knowledge base) before FredKI® is
  asked, so instructions like "connect the new knowledge base with the agent Lernbegleiter" work without ids.
- Works with a service account in FredKI®, limited to the folder (area) of the site. New capability
  `local/fredkicommander:fredki` (managers). Agents are published after changes (setting).
- Every change can be undone. Existing knowledge bases, agents and documents cannot be deleted from Moodle.
- API keys are shown once; the change log keeps only their beginning and they never go back to the AI model.

## 2.1.7 (2026-12-14)

- Added the LICENSE file (GNU GPL v3) in the plugin root.

## 2.1.6 (2026-12-07)

- Image search: if Openverse refuses the request or cannot be reached (Openverse blocks some data centres with
  HTTP 403), FredKI® searches Wikimedia Commons instead. Only public domain, CC0, CC BY and CC BY-SA images are used;
  the credit line names the author, the license and the file page as before. Only the search words are sent.

## 2.1.5 (2026-12-07)

- Failed look-ups are shown in the chat with their reason (e.g. "Image search … – failed: HTTP 403" or "The URL is
  blocked."), so a blocked or unreachable image search can be told apart from FredKI® not searching at all.
- The image search error names the cause: the cURL/Moodle message, or the HTTP code with Openverse's explanation.

## 2.1.4 (2026-12-07)

- An image "that fits the course": if FredKI® answers without searching although the image search is on, it is asked
  once more to search with English words for the course topic. It no longer claims that the search does not work.
- search_images tries again with fewer words when nothing is found.

## 2.1.3 (2026-12-07)

- New tool set_image_size: changes the displayed size (pixels or percent) and alignment of images in text and media
  areas, pages and descriptions, like the size fields of the image dialogue in the editor. Undo restores the text.
- add_image: optional "width".

## 2.1.2 (2026-12-07)

- The chat builds the course: an image "in the course" goes onto the course page (top of the general section), not
  into the course image. The course image, course settings and other settings are only changed when the user asks for
  exactly that ("Kursbild", "course image"); Moodle enforces this for the course image even if FredKI® plans otherwise.

## 2.1.1 (2026-12-07)

- An image found by the image search or attached in the chat is always stored in Moodle: if FredKI® puts it into the
  HTML of a text and media area ("src": "openverse:..."), Moodle turns the step into add_image.
- add_image with "cmid" adds the image below the text of an existing text and media area (undo restores the text).
- update_activity_setting: "content" of a text and media area means its text ("intro"), and the other way round.
- If steps of a plan cannot be carried out, FredKI® gets the errors and corrects the plan once before the user sees it.

## 2.1.0 (2026-12-07)

- New tool manage_activity: delete, move or duplicate activities and resources. Deleted activities go to the recycle
  bin (if it is on) and can be brought back with "undo".
- New tool set_course_image: sets the course image (overview, dashboard, course lists).
- New tool add_image: shows an image on the course page, by default at the top of the general section, with a credit
  line where the license asks for one.
- Images can be attached in the chat (JPG, PNG, GIF, WebP) and used for both tools.
- Optional image search (new setting "Image search (Openverse)", off by default): FredKI® finds free licensed images
  with search_images. Only the search words are sent to Openverse; for the course image only CC0/public domain images
  are used.
- add_activity: "position": "top" puts a new activity at the top of its section.
- No more placeholders: steps with example addresses or "insert URL here" are not carried out, FredKI® is asked once
  more and says plainly what it cannot do instead of reporting "done".
- course_overview shows the name of the current course image.

## 2.0.1 (2026-12-04)

- list_courses gives the number of participants of every course and sorts by it ("sort": participants), so questions
  like "the course with the most participants" need one look-up instead of one per course.
- In the last round FredKI® is told to answer with the data it has; answers like "I am checking the next course" no
  longer end a conversation.

## 2.0.0 (2026-12-04)

- Privacy: names in reports reach FredKI® only as pseudonyms like [[user:123]]; the chat shows the real names
  (new setting "Names in reports as pseudonyms", on by default). The AI server never sees them, also not in the
  chat history sent with later instructions.
- Security: undoing a change of a site setting or of a plugin needs moodle/site:config, also for managers who may see
  the change log of all users.
- Security: error messages are turned into plain text with DOMParser, so that no HTML of a message can run in the
  chat.
- Contents from a document are no longer started as a separate PHP process (exec); the open chat and the cron write
  them. The setting "Start contents at once" is removed.
- Privacy API: attached documents are listed as data sent to FredKI®.
- Tested automatically with Moodle 4.5, 5.0, 5.1, 5.2 and 5.3 on PostgreSQL and MariaDB.

## 1.9.1 (2026-12-04)

- Contents from a document no longer depend on the cron: while the chat is open, it writes one batch after the other
  itself. The background task (cron, or started at once) still takes over when the chat is closed; a lock makes sure
  that only one of them works on a job at a time. Jobs that were waiting for the cron go on as soon as the chat is open.

## 1.9.0 (2026-12-04)

- New read tool course_report: reports and statistics of a course – overview, time spent per participant
  (estimated from the standard log, sessions with pauses up to 30 minutes), sessions, actions, first and last access,
  views per activity, completion per activity and of the course, grade items and course totals. Period selectable.
- New read tool site_report: statistics of the whole site – accounts, active users, new users, logins, courses and the
  most active courses.
- FredKI® answers questions about time spent, activity, grades and completion directly instead of referring to the
  Moodle reports. Reports need report/log:view (grades: moodle/grade:viewall).

## 1.8.2 (2026-12-03)

- A clear message when the AI model sends an empty answer.

## 1.8.1 (2026-12-03)

- Contents from documents start at once as a separate PHP process on the server instead of waiting for the cron
  (setting "Start contents at once", needs the path to PHP in the system paths). The cron remains the fallback.

## 1.8.0 (2026-12-03)

- New content tools: add_glossary_entries, add_book_chapters and add_forum_discussion. Glossary entries and book
  chapters can also be written from an attached document in the background, like quiz questions.
- Activities can be renamed through update_activity_setting ("name"); page text ("content") and descriptions
  ("intro") are set the same way.
- A new quiz, glossary or book without the contents the user asked for is sent back to FredKI® at once.

## 1.7.2 (2026-12-03)

- Optional agent for contents: quiz questions can be written by a separate FredKI® agent (own endpoint and API key)
  with a simple prompt, so that the plan format of the control agent does not get in the way.

## 1.7.1 (2026-12-03)

- The time left for quiz questions only counts the time the background task really works, not the wait for the cron.

## 1.7.0 (2026-12-03)

- Quiz questions from a document are written in the background (Moodle ad-hoc task) without the time limit of the
  web server. The chat shows the progress, also after reloading the page, and can stop or continue the job.
  Requires the Moodle cron.

## 1.6.4 (2026-12-03)

- Quiz questions: the request uses the same answer format as all other instructions (plan step add_quiz_questions),
  because agents often have this format as their fixed system prompt. Questions are found in every common form.

## 1.6.3 (2026-12-03)

- Quiz questions: a batch that takes too long is tried again in smaller parts, one batch at a time, instead of
  stopping.
- History button at the top left of the chat (panel and full page).

## 1.6.2 (2026-12-03)

- Quiz questions in many more formats are understood (other key names, correct answer as text, letter or number,
  answers as list or object). Unusable questions are left out instead of stopping the whole batch.
- Administrators see the beginning of an unusable answer of the model in the error.

## 1.6.1 (2026-12-03)

- Faster: new setting "Faster answers without thinking" (on by default) adds "/no_think" for models like Qwen 3.
- Quiz questions: two batches run at the same time, smaller excerpts per batch, the progress card shows the time
  running and the time left.

## 1.6.0 (2026-12-03)

- Quiz questions from a document are written in small batches (3 at a time) after the quiz was created, so no
  request takes too long. A progress card shows how far it is; it can be stopped, continued and undone as a whole.
- Errors are shown as a card with "Try again".

## 1.5.3 (2026-12-03)

- The note about a long document is shown completely below the file name.

## 1.5.2 (2026-12-03)

- A plan that creates a quiz without questions is sent back to FredKI® at once, so the questions are created in the
  same step.

## 1.5.1 (2026-12-03)

- Long documents (up to about 250,000 characters) are kept completely. For each instruction FredKI® gets the parts
  that fit it best, or parts spread over the whole document. New setting "Document text per instruction".

## 1.5.0 (2026-12-03)

- Attach a document (PDF, Word, LibreOffice, PowerPoint, text) to the chat with the paper clip or by drag and drop.
  FredKI® can use its content, e.g. "Create a test from this document".
- New tool add_quiz_questions: multiple choice (one or several correct answers), true/false and short answer
  questions are written into the question bank of a quiz and added to it. Can be undone.
- PDF text is read with the bundled PdfParser library (LGPL-3.0); optionally with pdftotext.
- New activities no longer need a section: section 1 is used by default.
- "New chat" sits next to "History".

## 1.4.2 (2026-12-02)

- "Chat in courses" is switched on once during the upgrade (it is already on by default for new installations).

## 1.4.1 (2026-12-02)

- Without the course/website switch the chat shows where it works ("Website" or "This course").

## 1.4.0 (2026-12-02)

- History (Chronik): conversations are saved per user and per place (site or course) and can be opened again
  from a side bar. Up to 50 conversations are kept; each can be deleted. Included in the privacy export.
- After opening the chat in full size or reloading the page, the open conversation and the typed text are back.

## 1.3.1 (2026-12-02)

- The conversation and the text being typed are kept in the browser for 12 hours, so they survive opening the
  chat in full size or reloading the page. "New chat" starts over.
- Settings with a fixed list (e.g. the display format of a glossary) show their allowed values; FredKI® also
  understands the label, e.g. "Full with author".

## 1.3.0 (2026-12-02)

- New tools get_activity_settings and update_activity_setting: FredKI® can read and change the settings of every
  activity and resource (e.g. glossary, forum, quiz, assignment), including group mode and due dates. Every change
  can be undone.

## 1.2.0 (2026-12-02)

* Every installed activity type can be added (glossary, quiz, wiki, choice, database, feedback, lesson, book,
  folder, workshop and more), created with Moodle's own defaults.
* New tools: rename activities, add calendar events for the site or a course.
* Names are optional: the name of the activity type is used by default.

## 1.1.3 (2026-12-02)

* The conversation so far is part of each request, so FredKI® remembers earlier messages also with endpoints
  that only read the last message (e.g. MaxKB applications).
* Hints for course sections ("first section" = section 1) and for finishing a request after a question.

## 1.1.2 (2026-12-02)

* Technical errors of the AI model (HTTP 5xx) are retried once automatically and explained clearly.
* Shorter requests: only the last six chat messages are sent.
* Default timeout 180 seconds.

## 1.1.1 (2026-12-02)

* Fixed: after the first answer the input field stayed locked.
* FredKI® chooses sensible defaults for missing details instead of asking back.

## 1.1.0 (2026-12-02)

* New tools: site-wide groups (cohorts: create, members, enrol into a course), change and suspend users,
  site and category roles, change course categories, self enrolment and guest access, course groups and members,
  show or hide activities, forum and assignment as new content types.
* The switch between "This course" and "Website" sits above the input field.
* Integration tests for all tools including undo.

## 1.0.5 (2026-12-02)

* Direct link to the settings in the chat window and on the chat page (administrators only).

## 1.0.4 (2026-12-02)

* "/chat/completions" is added to the endpoint URL automatically, so the "Base URL" of the agent works as well.
* If the endpoint answers with a web page, the chat says clearly that the endpoint URL has to be checked.
* Connection problems are shown as a readable answer in the chat, including the address used.

## 1.0.3 (2026-12-02)

* Errors of the request are shown as readable text with technical details.
* The scope switch shows "Website" or the course name.

## 1.0.2 (2026-12-02)

* Switching between "This course" and "Website" keeps the chat; a short line shows where the next instructions apply.
* Administrators see the raw answer of the AI endpoint when it could not be used, to find configuration problems.

## 1.0.1 (2026-12-01)

* Stable release.
* Moodle looks up matching plugins in advance, so "switch off the activity Workshop" needs a single request.
* Empty answers from the AI endpoint are requested once more; replies are shown as plain text.
* Short hint to FredKI® and FredKI® hosting on the settings page and while no endpoint is configured.

## 1.0.0 (2026-12-01)

First public release.

* Chat for the whole site and for courses, with a discreet quick access button that slides the
  chat in on every page and a switch between course and site.
* Changes are carried out immediately or after confirmation (setting), logged and can be undone.
* Tools for settings, plugins, categories, courses, sections, content, blocks, users and
  enrolments; every step is checked against the rights of the user.
* Moodle looks up matching settings or the course structure in advance to keep requests short.
