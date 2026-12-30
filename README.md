# Looma Apparels — WordPress Theme (v2)

A multi-page website theme for **Looma Apparels**, built from the 2026 catalog.

Download **`looma-apparels.zip`** and upload it to WordPress. The `looma-apparels/` folder holds the same theme as source code.

## Pages

When you activate the theme, it creates every page and menu for you.

| Page | Address | What's on it |
|---|---|---|
| Home | `/` | Hero, bestsellers, dropshipping vs bulk, printing, pricing preview, why Looma, FAQs |
| Shop | `/shop/` | All 6 t-shirts, with a fit filter and price sort |
| Product pages | `/shop/oversized-tee-250-gsm-french-terry/` and so on | Colour picker that recolours the shirt live, front/back/printed views, size and quantity pickers, a price that updates with quantity, **Add to quote list** and **Order on WhatsApp** |
| Partner Program | `/partners/` | The Looma Partner App (print on demand): what it is, who it's for, 4 steps, features, products, pricing, tutorial videos, FAQ, key terms. **Become a partner** and **Partner login** go to partners.loomaapparels.com. Linked from the home page hero ("Become a Looma Partner") and the footer |
| Dropshipping | `/dropshipping/` | Print on demand, the 5-step process, couriers, sign-up form |
| Bulk Orders | `/bulk-orders/` | Benefits, who it's for, a volume price table, quote form |
| Printing | `/printing/` | DTF, Puff, HD, Embroidery and Screen Print, plus DTF charges and the DTF roll |
| Price Estimator | `/price-estimator/` | The instant estimator, plus the 4 price-guide examples |
| Size Guide | `/size-guide/` | Oversized and Regular tables, a measuring diagram, fit comparison |
| About Us | `/about/` | Story, numbers, values |
| Contact | `/contact/` | WhatsApp, phone, email, address, enquiry form, map |
| Quote List | `/quote/` | Items the customer added. They send the list by email or WhatsApp |
| Privacy Policy | `/privacy-policy/` | What data the site collects (forms, designs, WhatsApp, browser storage), sharing, retention, rights under India's DPDP Act 2023, grievance contact. Also set as WordPress's Privacy Policy page |
| Terms of Service | `/terms-of-service/` | Quotes and prices, payment, artwork rights, colour/size tolerance, production and delivery, cancellations, defects and returns, liability, governing law |

Links to both legal pages are at the bottom of every page (footer, next to the copyright). Their text lives in `page-privacy-policy.php` and `page-terms-of-service.php`; please check the business terms (advance payment, 48-hour defect window, 7-day blank exchange, refund time) match how you work. They are a starting point, not legal advice.

## Install (Hostinger + WordPress)

1. Open `https://yourdomain.com/wp-admin`. On Hostinger you can also go to **hPanel → Websites → Manage → WordPress → Admin panel**.
2. Go to **Appearance → Themes → Add New Theme → Upload Theme**.
3. Choose `looma-apparels.zip`, click **Install Now**, then click **Activate**.
4. Open your domain. The pages, the menu and the home page are already set up.

If the upload says *"The link you followed has expired"*, your upload limit is too small. Instead:

1. Open **hPanel → File Manager** and go to `public_html/wp-content/themes/`.
2. Upload the zip there, then right-click it and choose **Extract**.
3. Activate the theme under **Appearance → Themes**.

### If you see "Page not found"

Go to **Appearance → Looma Setup** in WordPress. It lists every page with a ✔ or ✖. Click **Fix everything**. That recreates any missing pages, turns on pretty links, sets the home page and switches to the Looma menu; your old menus stay under Appearance → Menus. If you use LiteSpeed Cache on Hostinger, click **Purge All** afterwards.

### After activating

- **Appearance → Customize → Looma Business Details**: set the phone, **WhatsApp number**, email (enquiry-form messages go here), address, Instagram/Facebook links, and the announcement-bar text.
- **Partner Program links and videos**: Appearance → Customize → Looma Business Details → "Partner Program…" / "Partner tutorial video…" fields. Paste a YouTube link (youtu.be or youtube.com) and it is embedded with the privacy-friendly youtube-nocookie player; empty video fields are hidden. Partner prices on the page are typed in `page-partners.php`.
- **Appearance → Customize → Site Identity**: set the site title, logo (optional; a LOOMA APPARELS wordmark shows otherwise) and site icon (favicon).
- **Pages → About Us**: the story text on this page is general marketing copy I wrote. Edit it in `page-about.php` to tell your own story.
- **Enquiry emails**: install the free **WP Mail SMTP** plugin and connect it to a Hostinger mailbox (`smtp.hostinger.com`, port 465, SSL). Without it, form messages may land in spam or not arrive. The WhatsApp buttons work without any setup.

## Colour note and order precautions

The full **Before you order** notes appear under the order buttons on every product page and in the Price Estimator summary. In Design your Product they are quiet, collapsed notes in step 1 (colour) and step 2 (artwork & proof), not next to the Send button. Colours can vary slightly between production batches, so order one sample and confirm the colour before a bulk order; no refunds for colour differences. The full **Before you order** list (colour sample, size check, approve the proof, high-resolution artwork, no returns once production starts, unboxing video within 48 hours, washing care) is on the Bulk Orders page and in a "Before you order" section on each product page. The same points are in the Terms of Service, two new FAQs and the WhatsApp messages. Edit the text in `inc/template-tags.php` → `looma_order_notice()` / `looma_order_precautions()`.

## Editing products and prices

Everything lives in one file: `inc/catalog.php`. Edit it in **Appearance → Theme File Editor → inc/catalog.php** or with Hostinger File Manager.

- **prices**: `'min'` is the smallest quantity for that price.
- **colours**: `array( 'Colour name', '#HEXCODE' )`. The shirt pictures recolour automatically.
- **display**: the colour shown on product cards.
- **shape**: `oversized`, `regular` or `fullsleeve` (which shirt drawing to use).
- **looma_dtf_prices()**: DTF print charges (A2 ₹200/175, A3 ₹135/100, A4 ₹95/70, A5 ₹60/50, A6 ₹40/30, Logo/Pocket ₹20/10, neck label ₹10/5). `single` applies to 1–9 pieces and `bulk` to 10 or more.
- **looma_shipping()**: default shipping for 1–9 pcs (₹60 Kerala / ₹80 outside Kerala per box of 3, +₹20 per extra piece); `bulk` = the piece count from which shipping is by weight (10).

The shop, product pages, estimator and quote list all update automatically.

> The catalog's quantity ranges overlap ("1–10", "10–25"). The site follows the catalog's own price guide, where 10 pieces get the 10+ price, so the tiers read 1–9, 10–24, 25–49, and so on.

## Design Studio (Design a Product)

At `/design/` customers upload artwork and see a **live mockup on the real t-shirt photos**:

- **Positions:** Front, Back, Left sleeve and Right sleeve, each with its own tab and print-area guide. Back views are made from the real photos.
- **Designs:**
  - Upload PNG / JPG / WEBP / SVG / PDF (drag & drop works), or add text with fonts, colours and outline. A PDF's first page is drawn at print resolution (up to 4000 px, transparent background) with the bundled pdf.js 3.11 (`assets/vendor/pdfjs`, loaded only when a PDF is chosen, font code evaluation off); the original PDF is sent with the design.
  - Several designs per position.
  - White backgrounds on JPGs are removed automatically, with a tick-box to undo.
- **Placing and sizing:**
  - Drag to move, corner handles to resize, top handle to rotate; sliders, arrow keys, and quick placements (Left chest, Centre chest, Full front A3, Max A2…).
  - Centre snapping, flip, duplicate, and "Copy to back / other sleeve".
  - Undo/redo; the design autosaves in the browser.
- **Print size and quality:** sizes are real inches (measured on a size M tee). A print-quality (DPI) warning appears for small images.
- **Live quote:** each position is priced as Logo / A4 / A3 / A2 DTF from its actual size, or embroidery by stitches. Quantity is entered per size. The neck label is free with A2/A3/A4, otherwise ₹10/pc (₹5/pc from 10 pcs). GST (5%) is added, then shipping: the customer picks **Kerala** (₹60) or **Outside Kerala** (₹80) per box of 3 pieces, +₹20 for each extra piece (not taxed) — for 1–9 pieces only. From 10 pieces the quote shows "Shipping: by weight" and the total excludes shipping.
- **Send on WhatsApp:**
  - The mockups and original artwork are uploaded to `wp-content/uploads/looma-designs/`, and WhatsApp opens with the full order plus the file links.
  - Every design appears in **WordPress admin → Design Requests**, with thumbnails, details and a delete button. An email per design is optional: **Appearance → Customize → Looma Business Details → "Also email me each design…"** (off by default).
- **Entry points:** "Design this tee" on every product page and "Design your own" on the home page.
- Print-area positions per t-shirt live in `inc/catalog.php` → `looma_mockup_zones()`.

### Embroidery size limit

An embroidered design can be at most **10 × 10 in** (one hoop), per design on each side. Resizing past it meets soft "rubber-band" resistance; on release, or when a side is switched to Embroidery, oversized designs ease back to 10 in with a critically damped spring and a short note. The size slider stops at the limit, and the print-type panel states it. Change `EMB_MAX` in `assets/js/designer.js` to adjust.

### Interface feel

Apple-style interaction layer at the end of `style.css`: instant press feedback on buttons and chips, larger grab areas on the design handles, frosted-glass header and phone total bar, toasts that ease in, and support for reduced motion, reduced transparency and increased contrast settings.

### Several products in one order

In step 4, **Save & add another product** stores the product being designed (t-shirt, colour, designs, print method, sizes) in the order and starts a fresh one. Saved products are listed at the top of the quote with **Edit** (swaps it back into the editor), **Duplicate** and **Remove**. Pricing works across the order: t-shirt tiers count all pieces of the same style (e.g. 6 black + 4 beige oversized = 10 → 10–24 tier for both), DTF 10+ and embroidery rates count the whole order. **Send order on WhatsApp** uploads every product's mockups (`p1-front-…jpg`) and artwork (`p1-…`) and sends one message with each product's details and the order total. The order is kept in the browser if the page is reloaded.

### Text

**Add text** opens a full text editor in step 3: 53 font families in a searchable picker (bold & display, clean sans, serif, script, retro, gothic/street and Malayalam — self-hosted in `assets/fonts/studio`, SIL OFL / Apache licences included, downloaded only when used), bold, italic, case (as typed / UPPER / lower / Title), alignment, any colour or a two-colour gradient, outline colour and thickness or outline-only (hollow) letters, curve (arch, smile, up to a full circle), letter spacing and line spacing. **Quick styles** apply ready looks (Classic, Varsity, Retro, Street, Gothic, Badge, Hollow). There are no shadow, glow or other effects, because DTF and embroidery cannot print them. **Download text as PNG** saves a transparent PNG at 300 DPI for its size on the shirt (at least 3000 px wide); the same print-resolution PNG is sent to the shop with the design. Font list: `looma_studio_fonts()` in `functions.php`.

### Remove background

In step 3 (Adjust) an uploaded image shows a preview. Tap a colour to make it transparent; tap more colours to remove several. **Auto** picks the background from the image edges, **+ White / + Black** add those colours, **Strength** widens the match, and **Only the background** keeps the same colour where it sits inside the design. **Download PNG · full size** saves the cut-out at the uploaded resolution (up to 16 megapixels; SVG at 4000 px). When the design is sent, the shop receives this transparent PNG next to the original file.

## Price Estimator / order builder

The **Price Estimator** page is a full order builder, for customers and for your own quoting.

- Add as many items as you like. Each item has its own t-shirt, colour, size breakdown (XS–XXL), front print and back print. Items can be duplicated or removed.
- Prints: DTF Logo / A4 / A3 / A2, or Embroidery by stitch count.
- Pricing follows the catalog:
  - T-shirt tiers count all pieces of the same style together.
  - DTF uses the 10+ rate from 10 pieces per order.
  - Embroidery is ₹7, ₹6 or ₹4 per 1,000 stitches for 1–9, 10–49 and 50+ pieces.
  - The neck label is free with an A2/A3/A4 print; otherwise each item can add it for ₹10/pc (₹5/pc from 10 pcs in the order).
- Shipping (1–9 pcs): Kerala ₹60 / outside Kerala ₹80 per box of 3 pieces, +₹20 for each extra piece, added after GST. From 10 pcs: "by weight", not added. Staff can type an exact shipping amount instead.
- Send the order on WhatsApp, by email (form below the builder) or copy it as text. **PDF** prints a proper quotation (save it as PDF from the print dialog).
- **Staff tools**: while logged in to WordPress, a yellow panel adds customer name/phone, discount (% or ₹), shipping and notes. These also appear on the PDF quotation. Visitors never see this panel.
- The order is saved in the browser, so it's still there after a refresh. **Start over** clears it.
- Embroidery and DTF rates live in `inc/catalog.php` (`looma_embroidery_rates()`, `looma_dtf_prices()`).

## About the images

All photos come from your **Looma catalog**. They were enhanced 4× with an AI photo upscaler (Real-ESRGAN) so they look sharp on the website.

- **Product photos**: `assets/img/products/{product-id}-{colour}.jpg`, for example `oversized-tee-250-gsm-french-terry-royal-blue.jpg`. Your catalog shows each tee in one colour, so the other colours were made by recolouring the real photo, which keeps its real folds and shading.
- **Fabric close-ups**: `{product-id}-detail.jpg` (the folded-tee photos from each catalog page).
- **Site photos**: `hero.jpg`, `dropship.jpg`, `bulk.jpg`, `storefront.jpg`, `print-*.jpg`, `guide-*.jpg` and `size-diagram.jpg`.

To use your own photos, replace a file with a JPG of the **same name**. Product photos look best at 600 × 680 px or larger, with the same proportions.

**Tip:** the catalog you sent is the compressed version. If you have the original, uncompressed catalog images or a photo shoot, send them; they will look even sharper.

## Security

Built into the theme (`inc/security.php`, `inc/designs.php`):

- Contact / quote form: nonce check, honeypot, max 6 messages per visitor per hour.
- Design Studio uploads: nonce check, only real PNG/JPG/WebP images or PDFs (checked by content, renamed, extension forced), max 12 files / 25 MB each / 80 MB per design (never more than the server's own PHP upload limits), 15 designs per visitor per hour, 300 per day site-wide. The uploads folder blocks `.json`, scripts and HTML from the web.
- Security headers (nosniff, SAMEORIGIN framing, referrer and permissions policy), WordPress version hidden, XML-RPC off, usernames not listed to visitors (`?author=` and the REST users list).
- All admin actions check permissions and nonces; all output is escaped.

Your part (WordPress / Hostinger):

1. Strong, unique admin password; admin username is not `admin`.
2. Turn on two-factor login (Hostinger: hPanel → WordPress → Security, or a plugin such as Wordfence / WP 2FA).
3. Limit login attempts (LiteSpeed Cache → Toolbox, Wordfence, or Limit Login Attempts Reloaded).
4. Keep WordPress, plugins and PHP updated (hPanel → WordPress → Overview → auto-updates); delete unused plugins and themes.
5. SSL on with "force HTTPS" (hPanel → Security → SSL).
6. Weekly backups (hPanel → Files → Backups) and Hostinger's malware scanner on.
