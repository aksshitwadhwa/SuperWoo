"""Build the GGM single-product Elementor template (container layout, export format 0.4)."""
import json
import random
import sys

random.seed(20261202)


def uid():
    return '%07x' % random.getrandbits(28)


def px(size):
    return {"unit": "px", "size": size, "sizes": []}


def box(top, right, bottom, left, unit="px"):
    return {"unit": unit, "top": str(top), "right": str(right), "bottom": str(bottom), "left": str(left), "isLinked": False}


def gap(size):
    return {"column": str(size), "row": str(size), "isLinked": True, "unit": "px", "size": size}


def widget(kind, settings=None):
    return {"id": uid(), "elType": "widget", "settings": settings or {}, "elements": [], "widgetType": kind}


def shortcode(code, css_class="", margin=None):
    s = {"shortcode": code}
    if css_class:
        s["_css_classes"] = css_class
    if margin:
        s["_margin"] = margin
    return widget("shortcode", s)


def container(children, inner=False, **s):
    settings = {"content_width": "full" if inner else "boxed", "flex_direction": "column"}
    if inner:
        # Elementor gives inner containers 10px padding by default; the design
        # aligns every column to the section edge.
        settings["padding"] = box(0, 0, 0, 0)
    settings.update(s)
    return {"id": uid(), "elType": "container", "settings": settings, "elements": children, "isInner": inner}


GALLERY_CSS = ".woocommerce div.product div.images .woocommerce-product-gallery__image:nth-child(n+2) {\r\n    width: 100%!important;\r\n}\r\n.elementor-kit-111 button,\r\n.elementor-kit-111 input[type=\"button\"],\r\n.elementor-kit-111 input[type=\"submit\"],\r\n.elementor-kit-111 .elementor-button {\r\n    background-image: none !important;\r\n}\r\n\r\n.slick-list.draggable {\r\n    border-radius: 10px !important;\r\n}\r\n\r\n.woo-product-gallery-slider img {\r\n    border-radius: 10px;\r\n}\r\n\r\ni.flaticon-back.slick-arrow {\r\n    margin-left: -30px;\r\n}\r\n\r\ni.flaticon-right-arrow.slick-arrow {\r\n    margin-right: -30px;\r\n}\r\n\r\n@media (max-width: 767px) {\r\n\r\n    i.flaticon-back.slick-arrow {\r\n        margin-left: -15px;\r\n    }\r\n\r\n    i.flaticon-right-arrow.slick-arrow {\r\n        margin-right: -15px;\r\n    }\r\n\r\n}\r\n.slick-prev.slick-arrow,\r\n.slick-next.slick-arrow {\r\n    display: none !important;\r\n}"

SECTION_PAD = box(0, 32, 0, 32)
SECTION_PAD_MOBILE = box(0, 16, 0, 16)


def section(children, top=80, top_mobile=40, **extra):
    s = {
        "boxed_width": px(1240),
        "padding": SECTION_PAD,
        "padding_mobile": SECTION_PAD_MOBILE,
        "margin": box(top, 0, 0, 0),
        "margin_mobile": box(top_mobile, 0, 0, 0),
    }
    s.update(extra)
    return container(children, **s)


TRUST = [
    ("fas fa-truck", "Free shipping over ₹999"),
    ("fas fa-lock", "Secure payment"),
    ("fas fa-shield-alt", "FSSAI approved · GMP certified"),
    ("fas fa-leaf", "100% natural ingredients"),
]


def trust_item(icon, text):
    return widget("icon-list", {
        "icon_list": [{"text": text, "selected_icon": {"value": icon, "library": "fa-solid"}, "_id": uid()}],
        "icon_color": "#2C6E22",
        "icon_size": px(18),
        "text_color": "#2B3E4E",
        "text_indent": px(10),
        "icon_typography_typography": "custom",
        "icon_typography_font_family": "Inter",
        "icon_typography_font_size": px(14),
        "icon_typography_font_size_mobile": px(13),
        "icon_typography_font_weight": "500",
    })


breadcrumb = section([
    widget("woocommerce-breadcrumb", {
        "text_color": "#5B6B78",
        "link_color": "#5B6B78",
        "text_typography_typography": "custom",
        "text_typography_font_family": "Inter",
        "text_typography_font_size": px(13),
    }),
], top=20, top_mobile=12)

gallery = container([
    widget("woocommerce-product-images", {
        "sale_flash": "",
        "image_border_radius": {"unit": "px", "top": "20", "right": "20", "bottom": "20", "left": "20", "isLinked": True},
        "thumbs_border_radius": {"unit": "px", "top": "10", "right": "10", "bottom": "10", "left": "10", "isLinked": True},
        "spacing": px(16),
        "spacing_thumbs": px(12),
        "sticky": "top",
        "sticky_on": ["desktop", "tablet"],
        "sticky_parent": "yes",
        "sticky_offset": 24,
        # Copied unchanged from the previous template #1065: the Woo Product
        # Gallery Slider plugin needs it to size its slides, or the main
        # image collapses to thumbnail width on some products.
        "custom_css": GALLERY_CSS,
    }),
], inner=True, width={"unit": "%", "size": 50, "sizes": []}, width_tablet={"unit": "%", "size": 100, "sizes": []}, width_mobile={"unit": "%", "size": 100, "sizes": []})

trust = container([trust_item(i, t) for i, t in TRUST], inner=True,
                  container_type="grid",
                  grid_columns_grid={"unit": "fr", "size": 2, "sizes": []},
                  grid_columns_grid_mobile={"unit": "fr", "size": 2, "sizes": []},
                  grid_rows_grid={"unit": "fr", "size": 2, "sizes": []},
                  grid_gaps={"column": "20", "row": "12", "isLinked": False, "unit": "px"},
                  background_background="classic",
                  background_color="#F4F8F5",
                  border_radius={"unit": "px", "top": "14", "right": "14", "bottom": "14", "left": "14", "isLinked": True},
                  padding=box(18, 20, 18, 20),
                  padding_mobile=box(14, 14, 14, 14))

summary = container([
    shortcode("[superwoo_pdp_heading]"),
    shortcode("[superwoo_pdp_price]"),
    widget("woocommerce-product-add-to-cart", {"_css_classes": "superwoo-pdp-buy", "show_quantity": "yes"}),
    shortcode("[ti_wishlists_addtowishlist]", css_class="swpdp-wishlist", margin=box(-10, 0, 0, 0)),
    trust,
    shortcode("[superwoo_pdp_tags]"),
], inner=True, width={"unit": "%", "size": 50, "sizes": []}, width_tablet={"unit": "%", "size": 100, "sizes": []}, width_mobile={"unit": "%", "size": 100, "sizes": []},
   flex_gap=gap(22), flex_gap_mobile=gap(18))

hero = section([gallery, summary], top=20, top_mobile=8,
               flex_direction="row", flex_direction_tablet="column", flex_direction_mobile="column",
               flex_wrap="nowrap", flex_align_items="flex-start",
               flex_gap=gap(56), flex_gap_tablet=gap(32), flex_gap_mobile=gap(20))

benefits = section([shortcode("[superwoo_pdp_benefits]")], top=96, top_mobile=40)
# The description only shows for products without benefits/ingredients, so it
# shares this section instead of leaving an empty gap of its own.
ingredients = section([shortcode("[superwoo_pdp_ingredients]"), shortcode("[superwoo_pdp_description]")],
                      flex_gap=gap(0))

info = section([
    container([shortcode("[superwoo_pdp_howto]")], inner=True, width={"unit": "%", "size": 42, "sizes": []}, width_mobile={"unit": "%", "size": 100, "sizes": []}),
    container([shortcode("[superwoo_pdp_accordion]")], inner=True, width={"unit": "%", "size": 58, "sizes": []}, width_mobile={"unit": "%", "size": 100, "sizes": []}, flex_justify_content="center"),
], flex_direction="row", flex_direction_mobile="column", flex_gap=gap(48), flex_gap_mobile=gap(24), flex_align_items="flex-start")

reviews = section([shortcode("[superwoo_pdp_reviews]")])
related = section([shortcode('[superwoo_pdp_related limit="4" heading="You may also like"]')])
related["settings"]["margin"] = box(80, 0, 96, 0)
related["settings"]["margin_mobile"] = box(40, 0, 40, 0)
sticky = container([shortcode("[superwoo_pdp_sticky]")], content_width="full", padding=box(0, 0, 0, 0))

template = {
    "content": [breadcrumb, hero, benefits, ingredients, info, reviews, related, sticky],
    "page_settings": {"preview_id": "8912"},
    "version": "0.4",
    "title": "Single Product – GGM redesign",
    "type": "product",
}

with open(sys.argv[1], "w", encoding="utf-8") as fh:
    json.dump(template, fh, ensure_ascii=False, indent=1)


def count(elements):
    total = 0
    for e in elements:
        total += 1 + count(e.get("elements", []))
    return total


print("elements:", count(template["content"]))
