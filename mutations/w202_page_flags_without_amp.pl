# W202_page_flags_without_amp: the editor's flags leave the ampersand, so an entity is decoded.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~JSON_HEX_TAG | JSON_HEX_AMP |~;
    $to = q~JSON_HEX_TAG |~;
}
s/\Q$from\E/$to/;
