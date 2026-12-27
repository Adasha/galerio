# swansea.art theme

Child theme of Galerio for <https://swansea.art>, based on the [Galerio Child Starter](../galerio-child-starter/README.md). Reproduces the appearance of the site's previous Eclecticon child theme.

| Part | Files | Contents |
| --- | --- | --- |
| Colours | `theme.json` | White, near-black text (#252525), red links (#cb3725; hover #dd3333) and Eclecticon's greys. Small text is #767676 instead of #828282, to pass WCAG AA on white. |
| Fonts | `theme.json`, `assets/fonts/montserrat/` | Montserrat for headings, menu and tagline, bundled with Latin Extended for Welsh letters such as ŵ and ŷ (SIL Open Font License, `OFL.txt`). Lato for text, from Galerio. |
| Header | `patterns/site-header.php`, `parts/site-header.html` | Site Logo, tagline, main menu, Log in link, search and social links. |
| Card | `patterns/card-overlay-right.php`, `parts/card-overlay-right.html`, `patterns/query-overlay-right.php` | Overlay card, centre right: the picture with the title and a button in a box at the centre right, for the front page's carousel, other carousels and Query Loops. Requires Galerio 3.0.0-alpha.22 and Galerio Blocks 0.8.1. |
| Project template | `patterns/template-project.php`, `templates/wp-custom-template-single-item-collection-project.html`, `theme.json` | Single-item collection (project), for collections: the content, embeds and images beside a narrow column with the title, dates, description and notes, then Galerio's Further reading. Requires Galerio 3.0.0-alpha.26. Moved from Galerio; collections already assigned the template keep it. |
| CSS | `style.css` | Tall exhibition cards on the collections archive, and helper classes used in page content: `add-padding`, `remove-padding`, `pull-up`, `no-para-spacing`, `no-bullet`, `section-spacer`, `bottom-text`, `standfirst`. |
| Galleries | `functions.php` | Kadence Advanced Galleries on works, exhibitions, articles and profiles open in Kadence's lightbox unless another option is set. Images linked to pages keep their links. |
| Review fields | `functions.php` | Private review checklist on profiles, for editors and administrators: Edited bio, Edited gallery, Editing comments. |

Jetpack Tiled Galleries use Jetpack's lightbox: Jetpack → Settings → Writing → Media → Carousel.

The front page uses Galerio's front page template and shows the content of the Home page.
