# DonorNexa CSS map

The old single `style.css` was split by page/area. All files are loaded in this exact order from `templates/layout.php` (later files override earlier ones), so the look of the site is unchanged.

To change one page's look, edit its file below. To add a new CSS file, create it and add a `<link>` line in `templates/layout.php` before `24-polish.css`.

| File | Responsible for |
|---|---|
| `00-variables.css` | Design tokens: colours, radii, shadows, light + dark theme variables (used by ALL pages) |
| `01-base.css` | Base reset, typography, container, skip-link, icons (used by ALL pages via templates/layout.php) |
| `02-navbar.css` | Header, navigation, theme toggle, mobile menu (templates/partials/navbar.php) |
| `03-buttons.css` | All button styles (.btn, .btn-primary, ...) used everywhere |
| `04-alerts.css` | Flash messages and alerts (templates/partials/flash.php) |
| `05-home-hero.css` | Home page hero, trust strip and stat cards (templates/public/home.php) |
| `06-emergencies.css` | Emergency cards and live board (templates/public/emergencies.php, partials/emergency_card.php) |
| `07-home-how-compat.css` | Home page 'How it works' and blood compatibility grid (templates/public/home.php) |
| `08-layout-helpers.css` | Panels, grids and layout helper classes shared by many pages |
| `09-auth-forms.css` | Forms and auth pages (templates/auth/login.php, register_donor.php, register_hospital.php) |
| `10-donor.css` | Donor portal (templates/donor/dashboard.php, profile.php, history.php) |
| `11-hospital.css` | Hospital console, tables, inventory vials (templates/hospital/*, donor directory, pagination) |
| `12-request-detail.css` | Request detail view (templates/hospital/request_detail.php, request_form.php) |
| `13-shared-components.css` | Shared helper components: filters, legends, notices, badges, settings (used by several templates) |
| `14-page-headers.css` | Page headers and view titles (all dashboards) |
| `15-donor-dashboard-extra.css` | Donor dashboard details (templates/donor/dashboard.php) |
| `16-inventory.css` | Blood inventory elements (templates/hospital/inventory.php) |
| `17-hospital-directory.css` | Hospital directory and verification banner (templates/admin/hospitals.php) |
| `18-avatar-badges.css` | Avatar and badge bits (profile/dashboard) |
| `19-admin.css` | Admin console, charts, audit table (templates/admin/*) |
| `20-footer.css` | Footer (templates/partials/footer.php) |
| `21-modal.css` | Confirmation modal (opened by js/app.js) |
| `22-responsive.css` | Responsive / mobile adaptations for all pages |
| `23-print-motion.css` | Reduced-motion and print rules |
| `24-polish.css` | Hospital-style finishing touches (calm teal accent, soft surfaces, clear focus rings). |
