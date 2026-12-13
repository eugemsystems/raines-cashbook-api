<?php

namespace Database\Seeders;

use App\Models\HelpArticle;
use App\Models\HelpCategory;
use Illuminate\Database\Seeder;

/**
 * The help centre that ships with the product. Idempotent: it adds what is missing and never overwrites an
 * article somebody has edited. Bodies use headings (##), lists (- or 1.) and **bold**.
 */
class HelpContentSeeder extends Seeder
{
    /** SHA-1 of texts shipped earlier: an article still holding one was never edited, so it is replaced. */
    private const FIRST_TEXTS = ['f05c61501ad6a8ab58c013c005b6770da8308d61', 'c4f83d61a5820c1cc8482b937cb527790a491eae', 'b49dc93340e86132fec621605a0ddce6612c7db2', 'bed29327c88e94216c10fcbfef5fc040020ee44d', 'b79f8ea81c614cf48923a96817e07996e8089496', '97bf7bd8757e092a72c796b72f5249633f1ac258', '22d175e2f09dd77f3037897df20ab4a48b619e17', '536d765b2f32e4c53e34e28a5c792d0954b95a35', '6530847126f143c1b0c33b41c56942bbbb4ae748', '60df69fa734a47834423cb71d7e137a1c7daa51b', 'e318a4ffcf9eea94b6d92799ed7dadd0b8f0c7b8', 'e059187b54d5eba467f13d3232054074437aa3a7', '95451b8fef3adf9f69abcc60fea1e8a03ccca118', 'af6f0eb4f2b623b639d594c7d4330d57f2b90e9f', '2040ee965711aaba388ac2a04118e68262e26c9e', '71c67abb92ed380d0b0e1184a3db5380604fcacd', '78d619abd4e6fb9f4bd43d4e81974b4a905e4e6a', 'ac9bf3f824bbc55bdce8270d4a68f42d922a0c02', '76ff5a0a6f94ef5cb36290cad77b05099720e7e2', 'b02bbe18683b5737127bf7865fe3584cb03694af', 'afff9a6f7d155f948702780996a9c61f9aa47e4c', '1e0b589150837e853d48f1bb289d0752500a4129', '2815438e1c80695bf2099c90d0aea1e186c9e8ee', 'efc5b0872816313b0be9e76e0ddb61ee7f911825', 'a3de0f8e13386ff32f137c1b8d022fc5a726154b', 'a41609c883a2bf814b20da9a5dc661e06aa00a20', '8e4be767dfbd70c48646ff069f519437bca384c6', '4901bd58bebc6705cff9d125c3f18136535fe80c', 'a9500da6c05bc416b0110aa24627eb559d22e997', '9107889fbb6b132943d7d9f87b40f7e1a38746be', 'b03a82e3492bd52605b8695cbccdeb2ff03ae47f', '022f13707cf64ce69239dcc14da0fdb370571e2d', 'b21344fb0905e1bd6e7c39ef7dbf65bccaeca5aa', '9361e88e3a7c068b09f6d414d1e471193b4250ac', '7309af70b4096a621e47370140648de548cca668', '3c98371517b55665a69cc9d481286261831188b5', '1e554a1e8a72dcfbf70f8bea479c1f8a9657e4ae', 'c22b8d0797516bf97f73d582a271c6fc3db9a344', '81c4a851397c8fef68d163dc6562bc20f0816a6f', 'f4ac54f944ee51a6841bf51bdf5ca5c427d11ebe', '885947c2214f7fd3e06d4acc268b2b4c7837ae9e', 'c41b57c7b6d5bd83d7fed72a7efc7b1f88bca848', 'a4bae4bcccbe9daf65b42b45e714ff8b25aaee65', '299be75ce44cc09f3f979ad6ded043d562f63184', '8525e7e5179a025b4d708d5e2386ce9923dc2fca', 'af23aa8654b6ba6d2afd870f6540cdcf9688257d', 'e48a85c11795990a6164b85e54e139a6cef69e96', 'a581e2d0ec83e659630911e11581fbcfc7693a9f', 'cd6829ce32bc0c42a9f3f46ec19d0f9e3a7e5373', '597cc200940d99cb01f01a1d3e3dffa1d46b0499', '34f95bc589dc07460ae21f00091eeaacff55e890', '5bf4f63e584536108fdf3769853a95755fc55afd', '0d92b4aa77b0cafa8944a7cbc9249f5b91a442aa', 'f99ba44c3078fa05048f59cd16f94c459a2dc19f', 'f5a4077ebf62f4bd9ed404e94f98420b86c72e96', 'eb154bf7161b15882d3f48420546d4a0f840e94a', '2136f5082a7e9843db4ddea00541fca530717f37', '636c5b08ffaa61c5047d7b7dcbdb39fd08fd609e', '40ecce0560d1e3a884963efb88a5ecb01c5186ed', 'ea1fd4de910f9fba0957d31480f03b7ebb9f6f1b', '37969c0f75e5f4226e780306eb1bea88b2ce27fc'];

    /** @var array<string, array{title: string, articles: array<string, array{string, string}>}> */
    private const CONTENT = [
        'basics' => ['title' => 'Basics', 'articles' => [
            'getting-started' => ['Getting started', <<<'MD'
Cashbook keeps track of the money coming into and going out of your business, so you always know your balance.

## Your first five minutes
1. **Create your business.** To add another one later, open the business name at the top and choose **Add New Business**.
2. **Open Book Keeping** in the menu and choose **Cashbooks**.
3. **Add a cashbook.** Type a name such as *Shop till* or *December Expenses* and press **Add book**. Many businesses keep one book per shop, per till or per month.
4. **Open the book** and press **Cash In** when money comes in, or **Cash Out** when it goes out.
5. **Type the amount**, check the date and time, add a short remark, and press **Save**.

## What you see in a book
- **Cash In**: all the money received.
- **Cash Out**: all the money spent or taken out.
- **Net Balance**: cash in minus cash out. A minus sign means more went out than came in.
- **Balance** on each row: the running balance after that entry. It shows only when no filters are on.

## Where to go next
- Add **Categories** and **Contacts** so your reports can tell you where money came from and went.
- Invite your staff under **Business Team**.
- Fill in **Business Settings** so your name and logo appear on invoices and reports.
- Press **Reports** in a book to see charts and download a PDF or Excel file.
MD],
            'menu-guide' => ['Find your way: what is in the menu', <<<'MD'
The menu on the left takes you to every part of Cashbook. Here is what each item is for.

## Book Keeping
Your day-to-day money: cashbooks, invoices, who owes you, cash-up, budgets, stock and more. See **The Book Keeping page**.

## Settings
- **Contacts**: your customers and suppliers.
- **Categories**: what money is for, such as Sales or Rent.
- **Tags & Custom Fields**: your own labels and extra boxes on entries.
- **ZIMRA Fiscalisation**: send invoices to ZIMRA as fiscal invoices.
- **Business Team**: invite staff and choose what they can do.
- **Business Settings**: name, logo, currency, timezone, tax details and the evening summary.

## Others
- **What's New**: the latest changes to Cashbook.
- **Help Docs**: these guides. Use the search to find a topic.
- **Contact Us**: send a message or files to our support team.

## At the top
- The **business name** switches between your businesses or adds a new one.
- **Support** opens Contact Us.
- Your **name** opens **Your Profile** and **Logout**.
- **Ask AI** at the bottom right answers questions about your money.
MD],
            'book-keeping-page' => ['The Book Keeping page', <<<'MD'
**Book Keeping** in the menu opens a page with a tile for each part of your bookkeeping. Press a tile to open it.

- **Cashbooks**: your books of money in and money out, with reports and downloads.
- **Invoices & Quotes**: send invoices and quotes, record payments and send receipts.
- **Who Owes Me**: customers who owe you and suppliers you owe, with reminders.
- **Daily Cash-up**: count the till at the end of the day and see any difference.
- **Budgets**: set a spending limit and see how you are doing.
- **Stock**: your products, what you sold and what to reorder.
- **Repeating Entries**: rent, wages and other entries that add themselves.
- **Cash Outlook**: how much cash you are likely to have in the weeks ahead.
- **Money Accounts**: your cash, bank and mobile wallets, and transfers between them.
- **Match Bank Statement**: upload a statement and tick off what matches your entries.
- **Auto-fill Rules**: let Cashbook pick the category from the description.
- **Receipt Inbox**: send a receipt by photo or email and Cashbook reads it for you.
- **Ask AI**: ask questions about your money in plain words.
- **Quick Entry (offline)**: add entries on your phone without a connection.

Each has its own guide in Help Docs with the full steps. Tiles marked **New** were added recently.
MD],
            'currencies-side-by-side' => ['Keep books in USD, ZiG and Rand side by side', <<<'MD'
Each cashbook, money account and invoice has its own currency. Totals are always shown per currency, for example **USD 1,240 · ZWG 8,500**, and never added together.

## Set it up
1. Open **Business Settings** and find **Other currencies used**.
2. Tick the currencies you work in, such as **ZiG** or **Rand**.
3. Press **Start a ZiG cashbook** beside it, or choose the currency when you add a cashbook.

## How it works
- A cashbook's currency is fixed once it has entries. To work in another currency, add another cashbook.
- Entries in a ZiG cashbook use a ZiG money account. If you have none, Cashbook makes a **Cash ZWG** account for you.
- Entries cannot be moved or copied between cashbooks in different currencies.
- **Invoices**: choose the currency on each invoice. A customer's next invoice starts in the currency of their last one. A payment can only go into a cashbook in the invoice's currency.
- **Who owes me**: balances are kept per currency. Choose the currency when you record a credit.
- **Transfers** between accounts in different currencies ask for the amount out and the amount in, and show the rate.
- **Reports** and the **evening summary** show each currency on its own line.
- **Budgets** count spending in your main currency only.
MD],
            'cashbooks' => ['Cashbooks: add, rename, copy and delete', <<<'MD'
A cashbook is a list of money in and money out, with a running balance. You can have as many as you need, for example one per shop, till or month.

## See your cashbooks
Open **Book Keeping** and choose **Cashbooks**. At the top you see the total **Cash In**, **Cash Out** and **Net Balance** of all your books. Choose **All Time**, **Today**, **This Month** and so on to change the period.

## Add a cashbook
1. Press **Add New Book**.
2. Type a name, or tap a suggestion such as *December Expenses*.
3. Press **Add book**.

## Rename, copy or delete
Use the buttons on the book's row:
- **Rename**: give it a new name.
- **Duplicate**: makes a new, empty book with the same settings, named *(copy)*. The entries are not copied.
- **Delete**: removes the book and all its entries. This cannot be undone.

## Sort
Use **Sort by** to list books by **Last Updated**, **Name** or **Balance**.

## Cashbook settings
Press the gear next to a cashbook's name to change its name, choose the category and payment mode new entries start with, archive it, or see its currency. **Business settings** is one link away from there.

## Cashbooks in other currencies
If your business also works in ZiG, Rand or another currency, each cashbook can have its own currency. See **Keep books in USD, ZiG and Rand side by side**.

## The company profile meter
While your business details are incomplete, a meter shows what is missing. Press **Complete profile** to fill them in.
MD],
            'how-do-i-import-entries-in-bulk' => ['How do I import entries in bulk?', <<<'MD'
Bring in many records at once from a file.

## Steps
1. Open the cashbook and choose **Add Bulk Entries**.
2. Choose a CSV, Excel (.xlsx) or JSON file. **The first row must be the column headings**, such as *Date, Type, Amount, Remarks*, with one entry on each row below. A file that starts straight with data is refused, so no row is lost.
3. Say how amounts are laid out: **one amount column**, or **separate cash in and cash out columns**.
4. Match your columns, then press **Check file**.
5. Review any problems and confirm the import.

## When rows have problems
The check lists exactly what is wrong and on which row of your file, for example *Date "31.13.2026" does not match the chosen format (first on row 2)*. Row 1 is the headings, so row 2 is your first entry. Common fixes:
- **Date**: choose the date format that matches your file, such as 31/01/2025.
- **Amount**: match the Amount column (or Cash in / Cash out), and use numbers such as 150 or 1,250.50.
- **Type**: use in, out, cash in, cash out, credit or debit.

You can also download the rows with problems as a CSV.

## Good to know
- A progress bar shows what is happening while the file uploads, is checked and is imported.
- You can **undo** a whole import if something is wrong.
- An old .xls file must first be saved as .xlsx.
MD],
        ]],
        'ai' => ['title' => 'AI & automation', 'articles' => [
            'bulk-cash-in' => ['Cash in or out many lines at once', <<<'MD'
Use this when several amounts share the same date, contact, category and payment mode.

## Steps
1. Open the cashbook and press **Cash In** (or **Cash Out**).
2. Choose **Many at once**.
3. Type or paste one entry per line.
4. Choose the date, time, contact, category and payment mode. They apply to every line.
5. Check the lines and the total, then press **Save**.

## Writing the lines
Separate the parts with **|**. The last amount is used, and the other parts become the remarks.

- `4102|$23` saves 23 with the remark 4102.
- `4103|Room 5|45.50` saves 45.50 with the remark 4103 · Room 5.
- `Lunch|81` saves 81 with the remark Lunch.

## Good to know
- A line without an amount is marked, and nothing is saved until it is fixed.
- Up to 100 lines can be saved at a time. Either all of them are saved or none.
- For a whole day sheet with expenses and totals, use **Paste Records** instead.
MD],
            'paste-records' => ['Paste records from a message or note', <<<'MD'
Copy a day sheet from WhatsApp, notes or email and turn it into records.

## Steps
1. Open the cashbook and choose **Paste Records**.
2. Paste the text, one amount per line.
3. Pick the date of the records and press **Read records**.
4. Check the table, correct anything, and save.

## How the text is read
- Lines are **cash in** until a line saying **EXPENSES**; after that they are **cash out**.
- Total lines are not saved. They are compared with your rows so you can spot mistakes.
- A brought-forward balance is left unticked, so it is not counted twice.
- Lines like "Collected by ..." are filed as **Cash Collection**, which is not an expense.
- Rows already saved on that date are marked and left unticked.

## Using free AI
Where a free AI key has been set up you can tick **Use free AI** for messy text. The text is sent to the AI provider, and free tiers may use it to improve their products.
MD],
            'ask-ai' => ['Ask AI about your business', <<<'MD'
**Ask AI** answers questions about the records in your business, for example what you spent most on this month.

## Steps
1. Choose **Ask AI** in the menu or the button at the bottom of the screen.
2. Type a question, or pick one of the suggestions.

## Good to know
- Until your service provider has set Ask AI up, it shows **Coming soon** and the button is hidden.
- Each business can ask a set number of questions a day.
- If Ask AI cannot answer, try again in a few minutes. A question that failed is not counted.
- Amounts in different currencies are kept apart: Ask AI gives one figure per currency.
- Check important figures against your reports.
MD],
        ]],
        'backup' => ['title' => 'Backup', 'articles' => [
            'is-my-data-backed-up' => ['Keeping a copy of my records', <<<'MD'
Your records are stored on the server, so they are there when you sign in from another device.

## Keep your own copy
1. Open a cashbook and choose **Reports**.
2. Pick **All Entries**.
3. Download it as **CSV**, **Excel** or **PDF**.

CSV, Excel and PDF are all available.
MD],
        ]],
        'entry-field' => ['title' => 'Entry fields', 'articles' => [
            'entry-fields-explained' => ['Entry fields explained', <<<'MD'
Every time money comes in or goes out, you add an **entry**. Open a cashbook and press **Cash In** or **Cash Out**.

## The fields
- **Cash In / Cash Out**: whether money came in or went out. You can switch it at the top of the form.
- **Amount**: required. You can type a sum, such as *100+200*3*, and Cashbook works it out.
- **Date** and **Time**: when it happened. They start as now; change them for an older entry.
- **Contact Name**: who paid you or who you paid. Pick one from the list or type a new name to add it.
- **Remarks**: what it was for, such as a bill number, item or quantity.
- **Category**: the purpose, such as Sales, Rent or Transport.
- **Payment mode**: how the money moved, such as cash, bank or EcoCash.
- **Tags**: tap any that apply, such as a project or trip. See **Tags and custom fields**.
- **Custom fields**: any extra boxes your business added, such as an invoice number.

## One entry or many
Choose **Many at once** to type several lines that share the same date, contact, category and payment mode. Each line becomes its own entry.

## Saving
- **Save** adds the entry and closes the form.
- **Save & Add New** adds it and leaves the form open for the next one.
MD],
            'editing-and-deleting-entries' => ['Editing and deleting entries', <<<'MD'
## Changing an entry
1. Open the cashbook.
2. Press the **pencil** at the end of the entry's row.
3. Change what you need and press **Save changes**.

To delete, press the **bin** at the end of the row.

## Who can do this
- Admins and accountants can edit entries.
- Employees can change only their own entries, within 24 hours.
- A deleted entry can be restored for a short time (60 minutes).
- If someone else changed the entry while you had it open, close it and open it again.
MD],
            'quotes-invoices-receipts' => ['Quotes, invoices and receipts', <<<'MD'
Bill your own customers and send them the document on WhatsApp.

## Make an invoice or quote
1. Open **Invoices & Quotes** and press **New invoice** or **New quote**.
2. Choose the customer, or **+ New customer** with their WhatsApp number.
3. Add a line for each thing you are selling, with quantity and price. Add a tax percentage if you charge it.
4. Under **How to pay, and notes**, say how the customer should pay you. It is filled in again next time.
5. Press **Create invoice** or **Create quote**.

## Send it
- **Send on WhatsApp** opens WhatsApp with a message and a private link. You press send.
- The customer opens the link without signing in and can print it or download the PDF.
- Anyone who has the link can see that document, so send it only to the customer.
- **Turn link off** stops it working. **New link** replaces it, so the old one stops working.

## Quotes
Mark a quote **Accepted** or **Declined**, or press **Make invoice** to turn it into an invoice.

## Payments and receipts
1. Open the invoice and enter the amount under **Record payment**. Part payments are fine.
2. Choose the cashbook the money went into.
3. Each payment gets a numbered receipt. Press the send button beside it to share it.

## Good to know
- Unpaid invoices also appear under **Who Owes Me**.
- An invoice with a payment cannot be edited. Remove the payment first.
- A cancelled invoice keeps its number and shows as cancelled.
- Your logo, address and contact details on the document come from **Business Settings**.
- To send invoices to ZIMRA, see **ZIMRA fiscal invoices**.
MD],
            'tax-per-invoice-line' => ['Tax on each invoice line', <<<'MD'
Each line of an invoice or quote can have its own tax code, so standard-rated, zero-rated and exempt items can sit on one invoice.

## Your tax codes
Open **Business Settings** and choose **Tax**. Every business starts with three codes you can edit:
- **Standard**: 15.5%. Check that it matches the current ZIMRA VAT rate.
- **Zero-rated**: 0%.
- **Exempt**: no tax.

You can add your own, change a rate, or turn a code off. If you use a ZIMRA fiscal device, you can type the device's **ZIMRA tax id** for each code.

## On an invoice
1. Choose the tax for each line under its description. New lines start with **Standard** if you ticked **We are registered for VAT**, otherwise with **No tax**.
2. Tick **Prices include tax** if the prices you typed already include it.
3. The totals show the subtotal without tax and the tax for each code.

Invoices made before this change keep their single **Tax %** and read exactly as they did.
MD],
            'zimra-fiscal-invoices' => ['ZIMRA fiscal invoices', <<<'MD'
Send your invoices to ZIMRA as fiscal invoices without buying a fiscal device.

## Set it up
1. Register a software device with ZIMRA. Use the model name and version shown on the **ZIMRA Fiscalisation** screen.
2. Open **ZIMRA Fiscalisation**, enter the device ID, serial number and activation key ZIMRA gave you, and press **Register with ZIMRA**.
3. Choose how invoices are sent and press **Save**.

## Automatic or manual
- **Automatic**: every invoice is sent to ZIMRA when you save it.
- **Manual**: open an invoice and press **Send to ZIMRA** when you are ready.

## Good to know
- A fiscal invoice shows a QR code and verification code, and cannot be edited.
- Each invoice is sent in its own currency, for example USD or ZWG. Currencies your device may not use are refused with a clear message.
- Cancelling a fiscal invoice sends ZIMRA a credit note in the same currency, with the same lines and taxes.
- Tax is sent line by line. Each tax code must match a tax ZIMRA allows for you: set its **ZIMRA tax id** under **Business Settings › Tax**, or use a rate the device lists.
- If ZIMRA cannot be reached, the invoice waits and is sent later, in order.
- You can close the fiscal day yourself, or let Cashbook close it every evening.
- Practice mode lets you try everything without contacting ZIMRA.
MD],
            'quick-entry-offline' => ['Quick entry on your phone, with or without a connection', <<<'MD'
Record money in and out on your phone, even where there is no signal.

## Set it up once, while online
1. Sign in on the phone and open your business.
2. Choose **Quick Entry (offline)** in the menu.
3. In the browser's menu choose **Add to Home screen** or **Install**.

## Record an entry
1. Pick the cashbook, then **Cash In** or **Cash Out**.
2. Enter the amount, check the date and time, add what you know and press **Save entry**.

## When there is no connection
- The entry is kept on the phone and listed under **Waiting to be sent**.
- It is sent when the connection returns and Cashbook is open. Press **Send now** to send it yourself.
- If an entry is not accepted, the reason is shown. Fix the cause and press **Try again**, or delete it.

## Good to know
- New cashbooks, categories and contacts appear on the phone after you open Quick Entry while online.
- Waiting entries live only on that phone. Do not clear the browser's data before they are sent.
- If you are signed out, sign in again with the same account to send them.
MD],
            'suggested-categories' => ['Categories for your type of business', <<<'MD'
Cashbook can set up the categories that businesses like yours usually need, so you do not have to type them.

## When you create a business
Choose your business category (for example Retail & Wholesale, Food & Hospitality, Services, Agriculture or Manufacturing). Your new business starts with the usual money in and money out categories for that trade, such as Seeds and Fertiliser for a farm, or Ingredients for a restaurant.

## For a business you already have
1. Make sure your business category is chosen in **Business Settings**.
2. Open **Categories** and press **Add suggested categories**.
3. Only the ones you do not have yet are added. Nothing you made or renamed is changed or removed.

## Good to know
- You can rename, archive or delete any category afterwards.
- Pressing the button again never adds duplicates.
MD],
            'whatsapp-receipts' => ['Send receipts by WhatsApp', <<<'MD'
If WhatsApp is switched on for your Cashbook, you can photograph a receipt and send it on WhatsApp.

## Set it up
1. Open **Receipt Inbox** and press **Email & settings**.
2. Under **WhatsApp your receipts**, tick **Accept receipts sent by WhatsApp**. The screen shows the number to send to.
3. Make sure your own phone number is saved on your profile. Cashbook knows it is you by that number.

## Good to know
- Only people in the business who can add entries are accepted.
- Receipts arrive in the inbox for you to check. Nothing is added until you accept it, unless you turned on auto-add.
- If you do not see the WhatsApp section, it has not been switched on for your Cashbook yet. You can still upload photos and PDFs.
MD],
            'receipt-inbox' => ['Receipt inbox: photograph or forward a receipt', <<<'MD'
Send a receipt or bill to Cashbook and it reads the shop, date and total for you.

## Upload a receipt
1. Open **Receipt Inbox** and press **Upload a receipt**.
2. Choose a photo or PDF of the receipt.
3. Check the shop, date and total, choose a category if you like, and press **Add to cashbook**.

## Email your receipts
1. Press **Email & settings** to see your own receipt address.
2. Forward bills and receipts to that address from your phone or computer.
3. They appear in the inbox for you to check.
4. To keep strangers out, list the email addresses you will send from.

## Good to know
- Cashbook says **Please check** when it is not sure of what it read. Correct any field before adding.
- **Not a receipt** removes something that should not be there.
- You can let very certain receipts be added by themselves in the settings.
MD],
            'auto-fill-rules' => ['Auto-fill rules: stop typing the same thing', <<<'MD'
Teach Cashbook once, and it fills in the category, payment mode or contact for you.

## Add a rule
1. Open **Auto-fill Rules** and press **New rule**.
2. Say when it applies: words in the remark (such as "fuel"), and if you like, cash in or cash out.
3. Choose what to fill in: the category, payment mode and/or contact.
4. Press **Save**.

## Where it works
Rules are used when you add entries, import files, paste records and match a bank statement.

## Old entries
Press **Try on old entries** to see how many existing entries would change. Press **Apply** to update them. The change can be undone.

## Good to know
- It only fills in what you chose and never changes anything else.
- **Pause** a rule to stop it without deleting it.
- Only owners and admins can change rules.
MD],
            'match-bank-statement' => ['Match your bank statement', <<<'MD'
Check that what your bank shows is what you recorded, and find anything missing.

## Start
1. Download your statement from your bank as a CSV file.
2. Open **Match Bank Statement**, press **New statement** and choose the account.
3. Enter the dates and the closing balance printed on the statement, choose the file and press **Upload and start**.

## Match the lines
- Press **Match automatically**. Lines that clearly match your entries are matched for you.
- Lines marked **Check this** show the entry it looks like. Press **Yes** to accept or **No** to reject.
- For a line with no match, choose one of your entries, **Add as new entry** (for example a bank fee you forgot) or **Ignore** it.
- Matched by mistake? Press **Unmatch**.

## Finish
When every line is dealt with and the bank balance agrees with yours, press **Finish**. You can reopen it later if needed.

## Good to know
- Only owners, admins and accountants can match statements.
- The same statement lines are never added twice if you upload overlapping files.
MD],
            'money-accounts' => ['Money accounts: cash, bank and mobile wallets', <<<'MD'
Keep each place your money sits as its own account, and move money between them.

## Add an account
1. Open **Money Accounts** and press **New account**.
2. Enter a name, choose the type (cash, bank, mobile money and so on) and how much is in it now.

## Move money between accounts
1. Press **Move money**.
2. Choose where it comes from and where it goes, and enter the amount.
3. Both sides are recorded for you, so your total stays correct.
4. Made a mistake? Press the bin next to the transfer in **Recent transfers** to undo it.

## Good to know
- The account marked **Main account** is the one used when you do not choose.
- **Hide** an account you no longer use. Its history stays and you can **Restore** it.
- Only people allowed to manage accounts can add or hide them.
MD],
            'recurring-entries' => ['Repeating entries: rent, wages and subscriptions', <<<'MD'
Set up money that comes or goes on a schedule once, and let Cashbook add it for you.

## Add one
1. Open **Repeating Entries** and press **New repeating entry**.
2. Choose Cash In or Cash Out, then enter a name, the amount and the cashbook.
3. Choose how often it repeats: every day, week, month or year, and when the first one is.
4. Tick **Add it to the cashbook by itself**, or leave it unticked to be asked each time.

## Day to day
- **Add it / Skip**: shown when something you asked to approve is due.
- **Pause** and **Resume**: stop it for a while without losing it.
- **Do it now**: add the next one straight away.
- **Delete**: removes the schedule. Entries it already added stay in your cashbook.

## Good to know
- The next 45 days are listed so you can see what is coming.
- Your cash outlook uses these entries to look ahead.
MD],
            'cash-outlook' => ['Cash outlook: will my money last?', <<<'MD'
See where your balance is heading over the next 30, 60, 90 or 180 days.

## What you see
- A plain sentence saying whether you are expected to run short, and when.
- Your money now, the expected amount at the end, and the lowest point.
- A chart with a shaded area for the best and worst case.
- The repeating entries that are planned.

## Good to know
- It works from your balance, your repeating entries and the pattern of your recent entries.
- With little history it only counts repeating entries, so add rent, wages and subscriptions in **Repeating Entries**.
- It needs permission to see totals.
MD],
            'stock-on-invoices' => ['Take stock off when you invoice', <<<'MD'
When you make an invoice, each line can be linked to a product from **Stock**.

## How to use it
1. Open **Invoices & Quotes** and press **New invoice**.
2. On a line, choose the product under **Product from stock**. The name and price are filled in for you and you can change them.
3. Save the invoice. The quantity comes off your stock straight away.

## Good to know
- If you edit the invoice, the stock is corrected to match. If you cancel it, the goods go back on the shelf.
- You cannot invoice more than you have. Cashbook tells you how many are left.
- Quotes do not touch stock. It moves when the quote becomes an invoice.
MD],
            'stock' => ['Stock: products, sales and what is left', <<<'MD'
Keep count of what you sell, see what it is worth and what you earn on it.

## Add your products
1. Open **Stock** and press **New product**.
2. Enter the name, the usual selling price and, if you wish, how many you have now and what each cost.
3. Set a **warn me at** number to be told when it is running low.

## Day to day
- **Sell**: enter how many. The price is filled in and can be changed. Choose a cashbook to record the money as cash in as well.
- **Receive stock**: enter how many arrived and what each cost. The average cost is updated, and the payment can go into a cashbook as cash out.
- **Correct the count**: for damage, loss or a recount. Use a minus number to take stock away, and say why.
- Made a mistake? Open the product and remove that line. The cash entry it made is removed too.

## What you see
- On hand for every product, with a tag when it is low.
- The value of your stock at cost and at selling prices, your sales this month and your profit on them (selling price less average cost).
- Staff who cannot see totals can sell, but they do not see costs or profit.

## Good to know
- You cannot sell more than is in stock.
- Quantities can have decimals, such as 2.5 kg.
- Running-low products are listed in the evening summary.
MD],
            'budgets' => ['Budgets: keep spending within a limit', <<<'MD'
Give each kind of spending a monthly limit and see how much of it is used.

## Set a budget
1. Open **Budgets** in the menu.
2. Choose a category, enter the monthly limit and press **Add budget**.
3. Change the limit or the warning level later, or remove the budget.

## How it works
- Only cash out entries in that category count, from the 1st of the month to the end of it, on the business's own clock.
- Spending in sub-categories counts towards the category above them.
- Transfers between your own accounts are never counted.
- The bar turns orange when you reach the warning level (80% unless you change it) and red when the limit is passed.
- Use the arrows to look at earlier months.

## Warnings
- After you save a cash out entry, a message tells you if its category is close to or over its limit.
- Overspent categories are added to the **evening summary**.

## Who can see it
- Owners, admins and accountants can see budgets. Staff without access to totals cannot.
- Only people who manage categories can change them.
MD],
            'mobile-money-statement' => ['Importing an EcoCash or other mobile money statement', <<<'MD'
Bring a whole wallet statement into a cashbook in a few minutes.

## Get the statement
- Ask for it as a **CSV or Excel** file from your wallet's portal or agent.
- A PDF cannot be read yet. Open it and save it as Excel, or copy it into a spreadsheet first.

## Import it
1. Open the cashbook and choose **Add Bulk Entries**.
2. Under **What are you importing?** choose **A mobile money statement** and pick the wallet.
3. Upload the file. Cashbook finds the date and amount columns, even with lines above them.
4. Read the notes, check the columns and press **Check file**.
5. Review the numbers and press **Import**.

## What happens to each line
- Money in and money out are taken from the statement's own columns, the sign of the amount, the balance, or words such as *received* and *send money*.
- A charge or tax on a transaction becomes its own cash out entry in **Mobile money charges**.
- Airtime purchases go to **Airtime**.
- Lines in another currency than the business's, and transactions that did not complete, are left out.
- A line that cannot be told apart as in or out is listed as a problem. Fix it in the file and upload again.

## Good to know
- Upload overlapping statements without worry: lines already in the book are skipped.
- **Undo import** removes everything the upload added.
MD],
            'evening-summary' => ['The evening summary', <<<'MD'
Have the day's figures emailed to the business owner, without opening the app.

## Switch it on
1. Open **Business Settings** and find **Evening summary**.
2. Choose the time and press **Save**.
3. Press **Send me a test** to see what arrives.

## What it says
- Money in, money out and the difference for the day.
- The biggest spending by category.
- Cash-up results, including a till that was short.
- What is owed to you and what you owe, with anything overdue.

## Good to know
- It goes to the business owner's email address.
- The time follows the business's own time zone. Entries recorded after it is sent are not in that day's message.
- Quiet days are skipped unless you untick that option.
- **Share on WhatsApp** opens WhatsApp with today's summary written out.
MD],
            'daily-cash-up' => ['Cashing up at the end of the day', <<<'MD'
Check that the cash in the till matches the cashbook, and record who took the money.

## Steps
1. Open **Daily Cash-up** in the menu and choose the cashbook and the day.
2. Check **Should be in the till**: the cash brought forward, plus cash in, minus cash out.
3. Count the till and enter the amount under **Counted**. A shortage or extra is shown at once.
4. If money is taken out, enter the amount under **Taken out** and who collected it.
5. Press **Save cash-up**. What is left starts the next day.

## Which payments count as cash
Tick the payment modes that end up in the till, usually **Cash**. Your choice is remembered.

## Good to know
- Do not also enter the money taken out as a **Cash Out** entry, or it is taken off twice.
- Employees can cash up books they may add entries to. They count without being shown what to expect.
- If entries for a day change after it was cashed up, the day is marked so you can check it.
- Admins and accountants can remove a cash-up to do it again.
MD],
            'who-owes-me' => ['Who owes me: credit sales and reminders', <<<'MD'
Keep track of what customers owe you and what you owe suppliers, and remind people on WhatsApp.

## Record credit
1. Open **Who Owes Me** in the menu.
2. Choose **They owe me** (you sold on credit) or **I owe them** (you bought on credit).
3. Choose the person, or **+ New person** with their WhatsApp number.
4. Enter the amount, the date and, if you agreed one, the **Pay by** date. Press **Add credit sale** or **Add credit purchase**.

## Record a payment
1. Open the person from the list.
2. Choose **They paid** (or **You paid**) and enter the amount.
3. Under **Also put it in a cashbook**, choose the book the money went into or came out of.
4. Press **Record payment received** (or **Record payment made**).

## Send a reminder
Press **Remind** next to a name. WhatsApp opens with the message written; you check it and press send. Nothing is sent automatically. Save numbers with the country code, for example +263771234567.

## Good to know
- Credit is not cash, so it does not change a cashbook until money is paid.
- Payments settle the oldest credit first. Anything past its **Pay by** date shows as overdue.
- If you edit or delete a payment's entry in the cashbook, the balance follows it.
- A person with a balance cannot be deleted from Contacts.
- Admins and accountants can see balances. Removing a payment that is in a cashbook needs permission to delete entries.
MD],
            'attaching-bills' => ['Attaching bills and receipts', <<<'MD'
Keep the proof with the money it belongs to.

## Steps
1. Press **Cash In** or **Cash Out**, or open an entry with the **pencil**.
2. Press **Attach bills** and choose the photos or PDF files.
3. Press **Save**.

Open the entry again to download a file or remove it. Entries with files show a paperclip in the list.

## Limits
- Up to 4 files on an entry, 5 MB each: JPG, PNG, GIF, WEBP or PDF.
- Files cannot be attached while adding **Many at once**; open the entry afterwards.
MD],
        ]],
        'category-payment-mode' => ['title' => 'Category & payment mode', 'articles' => [
            'tags-and-custom-fields' => ['Tags and custom fields', <<<'MD'
Add your own labels and boxes to entries, so you can group and find them later.

## Tags: group entries across categories
A category says *what kind* of money it is, such as Fuel or Rent. A tag says *what it was for*, such as a project, an event, a trip or a client. For example, tag *Wedding 2027* on a Fuel entry, a Catering entry and a deposit received, and see all three together.

1. Open **Tags & Custom Fields** in the menu.
2. Type a name, such as *Wedding 2027*, and press **Add tag**.
3. When you add or edit an entry, tap the tags that apply. An entry can have more than one.

To delete a tag, press the red **x** on it. It is taken off every entry that had it.

## Custom fields: your own boxes on entries
Use them for details the normal form does not ask for, such as an invoice number, a vehicle or an order number.

1. On the same screen, give the field a **Name**, such as *Vehicle*.
2. Choose the **Kind**: text, number, date, a list to pick from, or yes/no.
3. Tick **Must be filled in on every new entry** if you always need it.
4. Choose one cashbook, or every cashbook.

The new box appears when you add or edit an entry. Removing a field only hides it. What you saved on old entries is kept.


## Find them again
Filter a cashbook or its reports by a tag or a custom field value. See **Filter by tag or custom field**.
MD],
            'filter-by-tag-or-field' => ['Filter by tag or custom field', <<<'MD'
See only the entries for one project, trip or vehicle, with their totals.

## Filter a cashbook
1. Open the cashbook.
2. Under the filters, choose a tag from **Tags**.
3. To filter by a custom field, choose the field from **Custom field**, then the value. For a text field, type part of the text and press Enter.

The totals at the top show only the matching entries. Press **Clear** to see everything again.

## Reports and downloads
The same filters are on the reports page. Downloads for PDF, Excel and CSV include only the matching entries.
MD],
            'categories-and-payment-modes' => ['Categories and payment modes', <<<'MD'
**Categories** say what the money was for, such as Sales, Rent, Transport or Salaries. **Payment modes** say how it moved, such as cash, bank transfer or EcoCash.

## Why they matter
- The reports use them to show where your money came from and where it went.
- The **Spending by category** and **Income by category** charts are built from them.
- An entry without a category shows as *uncategorised*.

## Managing categories
1. Open **Categories** in the menu.
2. To add one, type the name, choose **Used for** (Cash In, Cash Out, or Cash In & Out) and press **Add category**.
3. Not sure what to add? Press **Add suggested categories** to get the usual ones for your type of business.
4. A category already used on entries is **archived** instead of deleted, so old entries keep it. Tick **Show archived** to see them again.

The **Used for** setting keeps the list short: a Cash Out category is not offered on a Cash In entry.

## Payment modes
Every business starts with common payment modes, such as Cash, Bank and EcoCash. Choose one on each entry. There is no screen yet for adding your own.
MD],
            'contacts' => ['Contacts', <<<'MD'
Contacts are the people and businesses you deal with: customers who pay you and suppliers you pay.

## Add a contact
1. Open **Contacts** in the menu.
2. Enter the **Name**. **Phone** and **Notes** are optional.
3. Choose the **Type**: **Customer** or **Supplier**.
4. Press **Add contact**.

You can also add one straight from an entry: type a new name in **Contact Name** and it is saved for you.

## Where contacts are used
- On entries, to record who paid or was paid.
- On **Invoices & Quotes**, as the customer.
- In **Who Owes Me**, to track what each customer owes you and what you owe each supplier.
- In the reports: the **Contact-wise** report and the **Top contacts** chart total the money for each one.
- In the cashbook filters, to see only one contact's entries.

Use the **Type** filter on the Contacts screen to list only customers or only suppliers.
MD],
        ]],
        'filters' => ['title' => 'Filters', 'articles' => [
            'filtering-entries' => ['Filtering entries', <<<'MD'
Filters narrow a cashbook to just the entries you want. The totals at the top change to match.

## The filters
- **Duration**: All Time, Today, Yesterday, This Month, Last Month, This Year, or your own dates.
- **Types**: Cash in or Cash out only.
- **Contacts**: one customer or supplier.
- **Payment Modes**: such as Cash or EcoCash.
- **Categories**: such as Rent or Sales.
- **Tags**: one tag, such as a project or trip.
- **Custom field**: pick one of your custom fields, then the value to look for.

## Search
Type in the search box and press Enter to find words in the remarks, or an exact amount. Press **/** to jump to the search box.

## Good to know
- You can combine filters. For example, Cash out + This Month + Transport.
- Press **Clear** to remove all filters at once.
- The **Balance** column shows only when no filters are on, because a running balance needs every entry.
- The same filters are on the reports page, and downloads include only what the filters show.
MD],
        ]],
        'reports' => ['title' => 'Reports', 'articles' => [
            'exporting-reports' => ['Exporting transactions', <<<'MD'
Download your entries as a PDF to print or share, or as Excel or CSV to work with in a spreadsheet.

## Steps
1. Open a cashbook and press **Reports**, or **Download PDF / Excel** on the reports page.
2. Choose a view:
   - **All Entries**: every entry, one per line, with a running balance.
   - **Day-wise**: totals for each day.
   - **Contact-wise**: totals for each customer or supplier.
   - **Category-wise**: totals for each category.
   - **Payment Mode-wise**: totals for each payment mode.
3. Check the **Preview**. Use **PDF Settings** for paper size, orientation and which columns to show.
4. Press **Download as PDF**, **Excel** or **CSV**.

## Good to know
- The download follows the filters you chose on the cashbook or reports page, such as a date range, category or tag.
- Your logo and business name come from **Business Settings**.
MD],
            'monthly-and-daily-reports' => ['Monthly and daily detailed reports', <<<'MD'
Open the reports and charts page of a cashbook and choose **Detailed: monthly & daily**.

## What the figures mean
- **Revenue**: money earned, not counting balances brought forward
- **Expenses**: money spent, not counting cash collections
- **Profit**: revenue minus expenses
- **Cash collected**: money collected or banked
- **Brought forward**: the balance carried from before
- **Net cash**: all cash in minus all cash out

You also see where the money came from and where it went, by category, and can download the figures as CSV.
MD],
            'reports-and-charts' => ['Reports and charts for a cashbook', <<<'MD'
Each cashbook has a reports page with charts and totals. Open the cashbook and press the chart button beside its name.

## The figures at the top
- **Total cash in** and **Total cash out** for the period.
- **Net balance**: cash in minus cash out.
- **Entries**: how many there are, on how many days, and the average per entry.
- A tip under them shows your **Biggest spending** category and your **Best day**.

## The charts
- **Cash flow**: money in and out over time, with the running net. Switch between **Daily** and **Monthly**.
- **Spending by category** and **Income by category**: where money went and came from.
- **Payment modes**: how much moved by cash, bank, mobile money and so on.
- **Top contacts**: who you received from or paid the most.

## Breakdown
The table at the bottom lists the totals by **Categories**, **Contacts**, **Payment modes** or **Days**.

## Filters
Use the filters at the top to choose the period, cash in or out, a contact, category, payment mode, tag or custom field. Everything on the page follows them. Press **Clear** to reset.

## Detailed and downloads
- **Detailed: monthly & daily** shows revenue, expenses and profit month by month. It follows the date range only.
- **Download PDF / Excel** downloads the entries. See **Exporting transactions**.
MD],
        ]],
        'business-profile' => ['title' => 'Business profile', 'articles' => [
            'business-profile-settings' => ['Business profile and currency', <<<'MD'
Open **Business Settings** in the menu to manage your business's details.

## What you can set
- **Logo**: printed on your quotes, invoices and receipts. PNG, JPG or WEBP, up to 2 MB.
- **Evening summary**: a daily email with the day's money in and out. See **The evening summary**.
- **Business details**: name, email, phone, category, type and team size.
- **Location**: address, city, country and timezone. The timezone decides what "today" means in your reports.
- **Main currency** and **Other currencies used**: see below.
- **Registration & tax**: your tax number and registration number.
- **Tax**: the tax codes your invoice lines use. See **Tax on each invoice line**.

Press **Save changes** at the bottom when you are done.

## Main currency
Your main currency is used for new cashbooks, accounts and invoices unless you choose another. Once your books have amounts it is **locked**, so nothing is relabelled by accident.

## Other currencies used
Tick every other currency you work in, such as **ZiG**, **Rand** or **Pula**. Press **Start a ZiG cashbook** beside a currency to create a cashbook in it straight away. A currency cannot be unticked while a cashbook or account still uses it.

## I entered everything in the wrong currency
Only the owner sees this. It relabels your main-currency amounts as another currency **without converting them**, for example when USD 100.00 should have been ZWG 100.00. You must type the business name to confirm, and the change is written to the activity log.

## Deleting the business
Under **Danger zone**, **Delete business** removes its books and entries. This cannot be undone. Only the Primary Admin can do it.
MD],
            'complete-your-profile' => ['Complete your company profile', <<<'MD'
The profile meter shows how complete your company details are.

1. Open **Business Settings**.
2. Look at the percentage and the list of missing details.
3. Fill them in and press **Save changes**.

A complete profile makes your business details ready for your team and your records.
MD],
            'adding-another-business' => ['Adding another business', <<<'MD'
1. Click the business name at the top of the screen.
2. Choose **Add New Business**.
3. Enter the name and currency, then save.

MD],
        ]],
        'business-team' => ['title' => 'Business team', 'articles' => [
            'inviting-team-members' => ['Inviting team members', <<<'MD'
Let your staff, partner or bookkeeper use Cashbook with you. Each person signs in with their own email.

## Invite someone
1. Open **Business Team** in the menu.
2. Enter their email address and **Choose a role**. See **What each role can do**.
3. For an **Employee**, tick the **Cashbooks they can use**. They see only those, and can add entries in them.
4. Press **Send invite**.
5. They get an email, open the link, and sign in or create an account with that same address.

## Choose an employee's cashbooks
Admins and accountants see every cashbook. An employee sees only the ones you give them.
1. Under **Members**, press **Choose cashbooks** below the employee's name.
2. Tick each cashbook they may use.
3. For each one, choose **Can add entries** or **View only**.
4. Tick **Sees totals** to show them the cash in, cash out and balance of that book.
5. Press **Save cashbooks**.

An employee with no cashbooks shows a warning: they cannot see anything until you give them one.

## Managing invitations
- Each invitation shows **Pending**, **Accepted**, **Revoked** or **Expired**, and the cashbooks chosen for it.
- Invitations last 7 days. Press **Resend** to send the email again.
- Press **Revoke** to cancel one. The link in the email stops working.
- Press **Invite again** to send a fresh invitation after one was revoked or expired.

## Managing members
- Change someone's role with the list beside their name.
- **Suspend** stops them signing in to this business for now. **Reactivate** lets them back.
- Press **Remove** to take away their access. Their past entries stay.
- The Primary Admin cannot be changed or removed.
MD],
            'roles-explained' => ['What each role can do', <<<'MD'
Each person in your business has a role. It decides what they can see and change.

## Primary Admin
The owner. Can do everything, including billing, deleting the business and handing it to someone else. There is only one.

## Admin
Runs the business day to day:
- Manages the team, cashbooks, money accounts and transfers.
- Adds, edits and deletes any entry.
- Manages categories, contacts, auto-fill rules and imports.
- Sees totals, reports and downloads, and can use Ask AI.

## Accountant
Looks after the books:
- Adds and edits any entry, but cannot delete them.
- Manages categories and contacts, matches bank statements and sets auto-fill rules.
- Sees totals and reports, and downloads them.
- Cannot manage the team, billing or business settings.

## Bookkeeper
Keeps the books up to date:
- Adds and edits entries in every cashbook, and records transfers.
- Matches bank statements.
- Sees totals, but not reports or downloads.
- Cannot delete entries, or change categories, auto-fill rules, the team or settings.

## Employee
Records money for the business:
- Adds entries and contacts.
- Changes or deletes only their own entries, and only within 24 hours.
- Sees only the cashbooks they are given, and totals only where allowed.

A deleted entry can be restored for 60 minutes.
MD],
        ]],
        'desktop' => ['title' => 'Desktop / PC', 'articles' => [
            'using-on-a-computer' => ['Using it on a computer', <<<'MD'
Cashbook runs in any modern web browser, such as Chrome, Edge, Firefox or Safari. There is nothing to install.

## Finding your way
- The **menu** on the left takes you to each part of Cashbook. On a phone, open it with the menu button at the top.
- The business name at the top switches between businesses, or adds a new one.
- **Back** at the top of a page returns to the previous one.

## Shortcuts
- Press **/** to search.
- In the amount box, type a sum such as *100+200* and Cashbook works it out.

## Tips
- Bookmark the sign-in page for quick access.
- On a phone, use **Quick Entry** to add entries even without a connection.
MD],
            'forgot-password' => ['Forgot your password', <<<'MD'
1. On the sign-in page press **Forgot password?**
2. Enter your email and press **Email me a link**.
3. Open the link in the email and choose a new password.

The link works for a limited time. If it has expired, ask for a new one.
MD],
            'sign-in-with-google' => ['Sign in with Google', <<<'MD'
You can use your Google account instead of a password.

1. On the **Sign in** page press the **Google** button above the form.
2. Choose your Google account.
3. That is all. You are signed in if a Cashbook account already exists with the same email.

## Good to know
- Cashbook only receives your name and email from Google, never your Google password.
- If you turned on two-step verification in Cashbook, sign in with your email and password instead.
- The Google button only shows when it has been set up for your Cashbook. If you do not see it, use your email and password.
MD],
        ]],
        'support' => ['title' => 'Getting support', 'articles' => [
            'whats-new-and-help' => ["What's New, Help Docs and Contact Us", <<<'MD'
Three places in the menu, under **Others**, help you learn Cashbook and get help.

## What's New
Lists every change we make, newest first. Look here when something looks different. Items are marked **New** or **Improved**.

## Help Docs
These guides. Browse by topic, or type in the search box to find one. Each guide explains a screen step by step.

## Contact Us
Send a message to our support team, and attach screenshots or files.
1. Open **Contact Us**, or press **Support** at the top of any page.
2. Enter a subject, choose a topic and priority, and describe what happened.
3. Press **Attach files** to add a screenshot if it helps, then **Send**.

Our replies appear under **Your tickets**, and we email you when we answer. See **Contact support and send files**.
MD],
            'support-tickets' => ['Contact support and send files', <<<'MD'
## Open a ticket
1. Press **Contact Us** in the menu.
2. Enter a subject, choose a topic and priority, and describe the problem.
3. Press **Attach files** to add screenshots or documents, then **Send**.

## Files you can attach
Images, PDF, CSV, text, Excel, Word and ZIP files. Up to 5 files per message, 10 MB each and 20 MB together.

## Following a ticket
- **Waiting for support**: we have your message.
- **Support replied**: it is your turn. We also email you.
- **Resolved**: we think it is fixed. Reply if it is not.
- **Closed**: finished. Send a new message if you still need help.

A red number on **Support** and **Contact Us** shows how many tickets have a reply you have not read. Opening the ticket clears it.

Choose a ticket under **Your tickets** to read the conversation, download files, reply or close it.
MD],
        ]],
    ];

    public function run(): void
    {
        $sort = 0;

        foreach (self::CONTENT as $slug => $category) {
            $model = HelpCategory::query()->firstOrCreate(['slug' => $slug], ['title' => $category['title'], 'sort' => $sort += 10]);
            $n = 0;

            foreach ($category['articles'] as $articleSlug => [$title, $body]) {
                $article = HelpArticle::query()->firstOrCreate(['slug' => $articleSlug], ['category_id' => $model->id, 'title' => $title, 'body_md' => $body, 'is_published' => true, 'sort' => $n += 10]);

                if (in_array(sha1($article->body_md), self::FIRST_TEXTS, true)) {
                    $article->update(['title' => $title, 'body_md' => $body]);
                }
            }
        }
    }
}
