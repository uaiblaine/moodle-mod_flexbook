# MKT_F_css_unscoped: one selector reaches every page of the site again.
BEGIN {
    $from = q~.iv-type-inactive .type-icon:where(.path-mod-flexbook *) {~;
    $to = q~.iv-type-inactive .type-icon {~;
}
s/\Q$from\E/$to/;
