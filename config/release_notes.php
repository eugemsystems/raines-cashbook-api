<?php

/*
 * What's New. ADD AN ENTRY HERE (at the top) WITH EVERY FEATURE CUSTOMERS WILL NOTICE.
 * ProductContentSeeder publishes entries that are not there yet, on every deploy; it never rewrites one.
 * The title identifies an entry, so do not reuse or rename a published title.
 */
return [
    [
        'title' => 'Sign up and sign in with Google',
        'badge' => 'New',
        'date' => '2026-12-11',
        'body_md' => <<<'MD'
- The **Sign up** and **Sign in** pages now have a **Google** button, so you can start your free trial without making a password.
- If you already have an account with the same email, Google signs you in to it.
MD,
    ],
    [
        'title' => 'Bank statement matching shows what it compares with',
        'badge' => 'Fixed',
        'date' => '2026-12-11',
        'body_md' => <<<'MD'
- Statement lines showed **No match** when your entries were recorded to a different account than the one chosen for the statement. The upload form now shows how many entries each account has for the statement dates, and suggests the account where your entries are.
- The matching page says plainly what it compares with: the account, all your cashbooks, the dates, and how many entries it found.
- If nothing was found in the chosen account, it shows where your entries are and lets you **Compare with** that account in one click, before you match anything.
MD,
    ],
    [
        'title' => 'Matching a bank statement is now step by step',
        'badge' => 'Improved',
        'date' => '2026-12-11',
        'body_md' => <<<'MD'
- The page now tells you what to do: **match automatically**, **deal with each line left**, then **finish**.
- After **Match automatically** you see what it did: how many lines were matched, how many need your confirmation, and how many are still open, with a button to jump to the first one.
- **Finish** always responds. If something is still open it tells you exactly what, and when it works you get a clear "finished" message.
- A **Needs you** tab shows only the lines that still need an answer.
- In the statements list, an unfinished statement shows how far along it is (for example 4 of 12 lines dealt with) and the button says **Continue matching**.
MD,
    ],
    [
        'title' => 'Cancel or delete a bank statement you started matching',
        'badge' => 'Improved',
        'date' => '2026-12-11',
        'body_md' => <<<'MD'
- On **Match Bank Statement**, a statement you have started but not finished now has **Cancel matching** and **Delete** next to Continue.
- Cancel matching throws away the matches and keeps the statement, so you can start again. Delete removes the statement as well.
- Your cashbook entries are never changed by either. A finished statement stays protected; reopen it first.
MD,
    ],
    [
        'title' => 'Clearer charts in cashbook reports',
        'badge' => 'New',
        'date' => '2026-12-11',
        'body_md' => <<<'MD'
- **Money in vs money out**: smooth lines for money in, money out and the net, by day, week or month. Point at the chart to see the figures for any day.
- **Balance over time**: what was left after each day, with the lowest and highest points marked.
- **Where the money went** and **where it came from**: your biggest categories as shares of the total, with amounts.
- **Busiest days of the week**: average money in and out on each weekday, so you can see your best days.
- Open a cashbook and choose **Reports** to see them.
MD,
    ],
    [
        'title' => 'Imports now say exactly what is wrong',
        'badge' => 'Improved',
        'date' => '2026-12-11',
        'body_md' => <<<'MD'
- When rows in an imported file have problems, the check now shows each problem and the row it is on, for example *Date "31.13.2026" does not match the chosen format (first on row 2)*, with a tip on how to fix it.
- The upload screen shows that the first row of a CSV or Excel file must be the column headings, with an example.
- A file that starts straight with data, without a heading row, is refused with the reason, so no row is lost.
MD,
    ],
    [
        'title' => 'Keep books in USD, ZiG and Rand side by side',
        'badge' => 'New',
        'date' => '2026-12-11',
        'body_md' => <<<'MD'
- Tick the currencies you work in under **Business Settings › Other currencies used**, then start a cashbook in each one.
- Every cashbook, money account and invoice keeps its own currency. Totals show one figure per currency, for example **USD 1,240 · ZWG 8,500**, and are never added together.
- **Who owes me**, invoices, reports and the evening summary all show each currency on its own line.
- Transfers between a USD and a ZiG account ask for both amounts and show the rate.
- Your main currency is now locked once your books have amounts, so nothing is relabelled by accident.
MD,
    ],
    [
        'title' => 'Tax per invoice line',
        'badge' => 'New',
        'date' => '2026-12-11',
        'body_md' => <<<'MD'
- Each invoice or quote line can have its own tax: **Standard**, **Zero-rated** or **Exempt**, or codes of your own.
- Tick **Prices include tax** when your prices already include it. The totals show the tax for each code.
- Edit your codes under **Business Settings › Tax**. Check that the Standard rate matches the current ZIMRA VAT rate.
- ZIMRA fiscal invoices now go in the invoice's own currency, with tax line by line, and credit notes match the original invoice.
MD,
    ],
    [
        'title' => 'Cashbook settings',
        'badge' => 'New',
        'date' => '2026-12-11',
        'body_md' => <<<'MD'
- The gear next to a cashbook's name now opens its own settings: name, currency, and the category and payment mode new entries start with.
- Archive a cashbook from there too. **Business settings** is one link away.
MD,
    ],
    [
        'title' => 'Choose which cookies our website may use',
        'badge' => 'New',
        'date' => '2026-12-10',
        'body_md' => <<<'MD'
- The first time you visit, a small popup asks whether to **Accept all** or keep **Only essential** cookies. We remember your answer for a year.
- Essential cookies keep you signed in. Extras, such as the chat assistant on our website, load only if you accept all.
- Change your answer any time from **Cookie settings** at the bottom of our website. Our **Cookie Policy** lists every cookie we use.
MD,
    ],
    [
        'title' => 'Our terms, privacy and billing policies are published',
        'badge' => 'New',
        'date' => '2026-12-10',
        'body_md' => <<<'MD'
- Our **Terms of Service**, **Privacy Policy**, **Cookie Policy**, **Acceptable Use Policy**, **Subscription, Billing and Refund Policy**, **Data Processing Agreement** and the list of **Service Providers** we use are now on our website, under **Legal** at the bottom of every page.
- They are written in plain language and explain what happens to your books, who can see them, and how billing works.
- You can also reach the Terms and Privacy Policy from your name at the top right of the app.
MD,
    ],
    [
        'title' => 'A new home page, with every plan side by side',
        'badge' => 'New',
        'date' => '2026-12-10',
        'body_md' => <<<'MD'
- Our home page has a fresh green look and lists everything Cashbook does, grouped by what you need it for.
- Every plan now shows its price, its limits and each feature it includes. Press **Compare every limit and feature** to see all plans in one table.
- New **Contact us** page: anyone can send us a question before signing up, and our team replies by email.
- The sign-in pages and the browser tab now show our own logo and icon.
MD,
    ],
    [
        'title' => 'Your accountant keeps the books, you run the business',
        'badge' => 'Improved',
        'date' => '2026-12-10',
        'body_md' => <<<'MD'
- Accounting-firm staff now see **Invoices & Quotes**, **Stock**, **Daily Cash-up**, **Budgets**, **Repeating Entries** and **Receipt Inbox** as view only. They can no longer send an invoice in your name or change how your shop runs.
- Firm staff cannot delete anything in your business, including invoices, payments, cash-ups and stock records.
- Your firm still does the bookkeeping: entries, Who Owes Me, money accounts, bank matching and auto-fill rules.
- Your own team keeps exactly the access it had.
MD,
    ],
    [
        'title' => 'Check, undo and protect what your accountant changes',
        'badge' => 'New',
        'date' => '2026-12-10',
        'body_md' => <<<'MD'
- New **Accountant changes** tab in **Business Settings**: every entry your accounting firm added or changed, with the old value next to the new one.
- Press **Undo** to put the old values back. Nothing is erased: the history keeps every step.
- Download the list as a **PDF** or **spreadsheet** to keep or share.
- Turn on **Protect my amounts** under **My accountant** so the firm can sort your entries but not change the amounts your team entered.
- You get an evening summary of what the firm did, and an email straight away if it changes an amount or many entries in one day.
MD,
    ],
    [
        'title' => 'Change your firm staff roles, including read only',
        'badge' => 'New',
        'date' => '2026-12-10',
        'body_md' => <<<'MD'
- On the **Team** tab of **For Accountants**, pick a new role beside anyone's name: manager, accountant, bookkeeper or **Read only**.
- **Read only** staff can open your clients' books, totals and reports, but cannot change anything. Good for trainees and reviewers.
- Only the firm owner can make someone a manager, and nobody can change their own role.
MD,
    ],
    [
        'title' => 'Know when you are in a client\'s books, and see who changed what',
        'badge' => 'New',
        'date' => '2026-12-10',
        'body_md' => <<<'MD'
- Working in a client's books for your accounting firm? A green bar now says whose books they are and which firm you work for, so you never confuse them with your own.
- Business owners choose what a firm may do: **Can edit** or **View only**, when inviting it or later under **Business Settings**, **My accountant**.
- New **Activity** tab in **Business Settings**: who added, changed or deleted entries and cashbooks, with the firm's staff clearly marked. Firms get an **Activity** tab showing their own staff's work across all clients.
- Trial and subscribe messages now show only to the business's own Primary Admin, and a client whose firm pays sees **paid by** that firm instead.
- Firm staff can start a firm of their own with **Start your own firm**, and keep working for the first one.
MD,
    ],
    [
        'title' => 'New Bookkeeper role',
        'badge' => 'New',
        'date' => '2026-12-09',
        'body_md' => <<<'MD'
- Invite someone to **Business Team** as a **Bookkeeper**. They add and edit entries in every cashbook and match the bank, but see no reports or downloads and cannot delete entries.
- Bookkeepers in an accounting firm now get this role in their clients' books, so the roles mean the same thing everywhere.
- The invite form now says what each role can do.
MD,
    ],
    [
        'title' => "Upload your firm's logo and browser icon",
        'badge' => 'Improved',
        'date' => '2026-12-09',
        'body_md' => <<<'MD'
- On the **Branding** tab of **For Accountants**, upload your logo and browser icon instead of pasting links. Large pictures are made smaller for you.
- Pasting a link still works, and long links are no longer cut short.
- The preview tells you when a link does not open a picture.
MD,
    ],
    [
        'title' => 'Switch between firms',
        'badge' => 'New',
        'date' => '2026-12-09',
        'body_md' => <<<'MD'
- On more than one accounting firm? Pick the firm from the **Firm** list at the top of **For Accountants**. Each firm has its own clients, requests and team.
- Emails about a firm, and the "You're on the team" card, now open that firm in the portal.
MD,
    ],
    [
        'title' => 'Invite your accountant by email',
        'badge' => 'Improved',
        'date' => '2026-12-09',
        'body_md' => <<<'MD'
- Invite codes are gone. Under **Business Settings**, **My accountant**, type your accounting firm's email and press **Invite firm**.
- The firm gets an email and answers on the new **Requests** tab of **For Accountants**, choosing who pays for the plan.
- Their team gets access only once the firm accepts, and you can take the invitation back or remove access at any time.
MD,
    ],
    [
        'title' => 'Easier start for accounting firm staff',
        'badge' => 'New',
        'date' => '2026-12-09',
        'body_md' => <<<'MD'
- People you add to your firm's team now get an email with a link to the accountant portal.
- When they open Cashbook, a card tells them which firm they joined, with a button into the portal, even if they have no business of their own.
- On the **Team** tab, **People you already work with** lists everyone who joined one of your businesses. Press **Add** or **Add all**.
MD,
    ],
    [
        'title' => 'Tabs on the busiest pages',
        'badge' => 'Improved',
        'date' => '2026-12-09',
        'body_md' => <<<'MD'
- **For Accountants**, **Business Settings**, **Subscription & Billing**, **ZIMRA Fiscalisation**, **Tags & Custom Fields** and **Business Team** now show one part at a time, in tabs along the top.
- Numbers on a tab show how many items it holds; a red dot means something there needs you.
- The page remembers the open tab when you refresh, so you can also share a link to it.
MD,
    ],
    [
        'title' => 'Your invoice as a PDF with every payment',
        'badge' => 'New',
        'date' => '2026-12-09',
        'body_md' => <<<'MD'
- When you pay for your plan, the receipt email now has the invoice attached as a PDF.
- Under **Subscription & Billing**, press **PDF** beside any invoice to download it.
- The plans are now listed from the cheapest up, with shorter cards. Press **+** on a card to see everything the plan includes.
MD,
    ],
    [
        'title' => 'Choose which cashbooks each employee can use',
        'badge' => 'New',
        'date' => '2026-12-09',
        'body_md' => <<<'MD'
- When you invite an employee, tick the cashbooks they can use.
- Under **Business Team**, press **Choose cashbooks** to change them at any time.
- For each cashbook, let them add entries or only view, and choose whether they see the totals.
MD,
    ],
    [
        'title' => 'Filter by tag or custom field',
        'badge' => 'New',
        'date' => '2026-12-09',
        'body_md' => <<<'MD'
- On a cashbook and its reports, filter entries by a tag, such as a project or a trip, and see its totals.
- Filter by a custom field too: pick the field, then the value you are looking for.
- PDF, Excel and CSV downloads follow the filters you chose.
MD,
    ],
    [
        'title' => 'ZIMRA fiscal invoices',
        'badge' => 'New',
        'date' => '2026-12-09',
        'body_md' => <<<'MD'
- Send your invoices to ZIMRA from Cashbook. No fiscal device to buy: enter the details ZIMRA gave you under **ZIMRA Fiscalisation**.
- Choose **Automatic** (every invoice is sent when you save it) or **Manual** (you press **Send to ZIMRA**).
- Fiscal invoices show a QR code and verification code, and cancelling one sends a credit note.
- Included in every paid plan.
MD,
    ],
    [
        'title' => 'Clearer emails and easier email confirmation',
        'badge' => 'Improved',
        'date' => '2026-12-07',
        'body_md' => <<<'MD'
- All our emails have a cleaner, friendlier look.
- The confirm-your-email link now works on any device, even when you are not signed in.
- Security emails send you to the right place to reset your password.
MD,
    ],
    [
        'title' => 'Invoices now take stock off the shelf',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Link an invoice line to a product from **Stock**, and the quantity comes off when you save.
- Edit or cancel the invoice and the stock follows.
MD,
    ],
    [
        'title' => 'Tags and custom fields',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Open **Tags & Custom Fields** to make your own tags and extra boxes for entries, such as an invoice number.
- They show when you add or edit an entry.
MD,
    ],
    [
        'title' => 'A look of your own for accountant firms',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- In **For Accountants**, add your logo, colours and sign-in wording, and set up your own web address.
- Your clients see it on the sign-in page.
MD,
    ],
    [
        'title' => 'Receipts by WhatsApp',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- In **Receipt Inbox**, switch on WhatsApp and send a photo of a receipt from your phone.
MD,
    ],
    [
        'title' => 'A new Book Keeping page',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- The menu is shorter: open **Book Keeping** to see every tool as a big coloured card.
- Each page has a **Back to Book Keeping** button to bring you back.
MD,
    ],
    [
        'title' => 'A Free plan after your trial',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- When your trial ends you now move to a **Free plan** instead of being locked out. You can keep adding entries.
- Need more? Upgrade any time from **Subscription & Billing**.
MD,
    ],
    [
        'title' => 'Refer a friend, get free days',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Find your personal link under **Subscription & Billing**, in **Refer a friend**.
- When a friend signs up with it and pays for a plan, you both get free days.
MD,
    ],
    [
        'title' => 'Accountant plan',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- A new, lower-priced plan for accountants and bookkeepers, with the client portal included.
- Accountants also earn free days when a client they invite subscribes.
MD,
    ],
    [
        'title' => 'Categories made for your trade',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- New businesses start with categories that suit their trade: farming, food, retail, services or manufacturing.
- Already have a business? Open **Categories** and press **Add suggested categories**.
- Nothing you made is ever changed.
MD,
    ],
    [
        'title' => 'Accountant portal: one place for all your clients',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Accountants and bookkeepers can open **For Accountants** to set up a firm and add their team.
- Invite a client with a code. The owner gives access in **Business Settings**, under **My accountant**, and can remove it any time.
- See which clients need attention, and add the same auto-fill rule to all of them at once.
MD,
    ],
    [
        'title' => 'Receipt inbox: send a receipt, we read it',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Open **Receipt Inbox**, upload a photo or PDF, or forward receipts to your own address.
- Cashbook reads the shop, date and total. You check it and add it to your cashbook in one press.
- Choose to let very certain receipts be added by themselves.
MD,
    ],
    [
        'title' => 'Auto-fill rules: type it once, never again',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Open **Auto-fill Rules** and say, for example, that a remark containing "fuel" is the category Transport.
- It fills in the category, payment mode or contact when you add, import or paste entries.
- Try a rule on your old entries first, then apply it.
MD,
    ],
    [
        'title' => 'Match your bank statement with your cashbook',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Open **Match Bank Statement** and upload the CSV file from your bank.
- Cashbook matches the lines with your entries and shows you only what needs a look.
- Add a missing bank fee in one press, and finish when the balances agree.
MD,
    ],
    [
        'title' => 'Money accounts: see every pot of money and move between them',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Open **Money Accounts** to see your cash box, bank and mobile wallet side by side, with what is in each.
- Add a new account, or hide one you no longer use.
- Move money from one account to another and undo it if you slip.
MD,
    ],
    [
        'title' => 'Cash outlook: see if your money will last',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Open **Cash Outlook** to see where your balance is heading over the next 30 to 180 days.
- A plain sentence tells you if you may run short, and when.
- Rent, wages and other repeating entries are counted automatically.
MD,
    ],
    [
        'title' => 'Repeating entries now have their own page',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Open **Repeating Entries** to set up rent, wages or subscriptions once.
- Choose whether they are added by themselves or wait for your approval.
- Pause, resume, run now or delete, and see what is coming in the next 45 days.
MD,
    ],
    [
        'title' => 'Simple stock: what you have, what it cost, what you made',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Open **Stock** to list what you sell, with how many are left and a warning when it runs low.
- Record a sale or a purchase and, if you wish, it goes into a cashbook for you.
- See the value of your stock and your profit this month.
- Running-low items are also listed in the evening summary.
MD,
    ],
    [
        'title' => 'Budgets: a monthly limit for each kind of spending',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Open **Budgets** and set a monthly limit for categories such as fuel, rent or stock.
- Watch each month fill up, with a warning as you get close and a notice when you are over.
- When you add a cash out entry, you are told if it takes that category near or over its limit.
- Overspent categories also appear in the evening summary.
MD,
    ],
    [
        'title' => 'Import your EcoCash statement',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- In **Add Bulk Entries**, choose **A mobile money statement** and upload your EcoCash, OneMoney or Telecash statement.
- Columns, dates and money in or out are worked out for you, and each charge becomes its own entry.
- Anything already recorded is skipped, so you can upload overlapping statements.
MD,
    ],
    [
        'title' => 'Your day by email, every evening',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Switch on the **Evening summary** under **Business Settings** and choose the time.
- The owner gets money in and out, biggest spending, cash-up results and who still owes.
- Quiet days can be skipped, and today's summary can be shared on WhatsApp.
MD,
    ],
    [
        'title' => 'Quick entry on your phone, even with no connection',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Add Cashbook to your phone's home screen and it opens on **Quick Entry**.
- Record money in and out with no data or signal; entries wait on the phone.
- They are sent by themselves when you are back online, without being recorded twice.
MD,
    ],
    [
        'title' => 'Daily cash-up',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Open **Daily Cash-up** to compare what should be in the till with what you count.
- Shortages and extras are shown, with who collected the money and what is left for tomorrow.
- Staff can count without being shown the expected figure.
MD,
    ],
    [
        'title' => 'Your logo on invoices, and links you can switch off',
        'badge' => 'Improved',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Add your logo under **Business Settings**; it appears on quotes, invoices and receipts.
- **Turn link off** or make a **New link** for any quote or invoice you have shared.
- Plans may now limit the number of invoices and quotes per month.
MD,
    ],
    [
        'title' => 'Quotes, invoices and receipts for your customers',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Open **Invoices & Quotes** to bill your own customers.
- Send a private link on WhatsApp, which your customer can print or download as a PDF.
- Turn an accepted quote into an invoice with one press.
- Record full or part payments, put them into a cashbook and send a numbered receipt.
- Unpaid invoices show under **Who Owes Me**.
MD,
    ],
    [
        'title' => 'Who owes me: credit sales, supplier debts and WhatsApp reminders',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Open **Who Owes Me** to record sales and purchases on credit, with a date to pay by.
- See at a glance what is owed to you, what you owe and what is overdue.
- Record part payments and put them straight into a cashbook.
- Press **Remind** to open WhatsApp with a polite message already written.
MD,
    ],
    [
        'title' => 'Edit entries, attach bills and reset your password',
        'badge' => 'New',
        'date' => '2026-12-06',
        'body_md' => <<<'MD'
- Press the **pencil** on an entry to change it.
- **Attach bills**: add up to 4 photos or PDF files to an entry.
- **Forgot password?** on the sign-in page emails you a link to choose a new one.
- The app now fits phone screens.
- Plan limits on entries per cashbook and file storage now apply. Nothing is removed if you are over a limit, but you cannot add more.
MD,
    ],
    [
        'title' => 'Entry times follow your business timezone',
        'badge' => 'Fixed',
        'date' => '2026-12-05',
        'body_md' => <<<'MD'
Entry dates and times are now entered and shown in your business's timezone, the same one your reports use. Some screens could show them a few hours off. You can change the timezone under **Business Settings**.
MD,
    ],
    [
        'title' => 'Cash in many lines at once',
        'badge' => 'New',
        'date' => '2026-12-05',
        'body_md' => <<<'MD'
Press **Cash In** or **Cash Out**, then **Many at once**. Type or paste one entry per line, for example `4102|Room 5|$23`, and choose the date, contact, category and payment mode once for all of them. You see each line and the total before saving.
MD,
    ],
    [
        'title' => 'See when support has replied',
        'badge' => 'Improved',
        'date' => '2026-12-05',
        'body_md' => <<<'MD'
A red number now appears on **Support** at the top and on **Contact Us** in the menu when support has replied and you have not read it yet. Press it to open the ticket; reading the reply clears the number.
MD,
    ],
    [
        'title' => 'Support tickets with file uploads',
        'badge' => 'New',
        'date' => '2026-12-05',
        'body_md' => <<<'MD'
**Contact Us** now works as a ticket desk.

- Choose a topic and priority, and attach screenshots, PDF, Excel or CSV files.
- See each ticket's status, read our replies and download the files we send you.
- Reply with more files, or close the ticket when you are done.
- We email you when support replies.
MD,
    ],
    [
        'title' => 'Clearer invitation statuses',
        'badge' => 'Improved',
        'date' => '2026-12-05',
        'body_md' => <<<'MD'
Invitations on **Business Team** are now labelled **Pending**, **Accepted**, **Revoked** or **Expired**, with the date. A revoked or expired invitation can be sent again.
MD,
    ],
    [
        'title' => 'Use AI with your records and reports',
        'badge' => 'New',
        'date' => '2026-12-05',
        'body_md' => <<<'MD'
- **Paste Records**: paste a day sheet and it is turned into cash in and cash out records for you to check. A free AI reader can help with messy text where it has been set up.
- **Detailed reports**: monthly and daily revenue, expenses and profit, with where the money came from and where it went.
- **Ask AI**: ask questions about your business records, where your provider has switched it on.
MD,
    ],
    [
        'title' => 'Bulk uploads',
        'badge' => 'New',
        'date' => '2026-12-05',
        'body_md' => <<<'MD'
Open a cashbook and choose **Add Bulk Entries** to upload a CSV, Excel or JSON file.

- Works with one amount column or separate cash in and cash out columns
- Shows progress while uploading, checking and importing
- A whole import can be undone
MD,
    ],
    [
        'title' => 'Plans, invoices and more businesses',
        'badge' => 'New',
        'date' => '2026-12-05',
        'body_md' => <<<'MD'
- See each plan's usage limits and how much you have used
- View an invoice and press **Pay** to choose a payment method
- Upgrade, downgrade or cancel your subscription
- **Add New Business** from the business name at the top
- A meter shows how complete your company profile is
MD,
    ],
];
