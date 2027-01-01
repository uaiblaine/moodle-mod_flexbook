# SKK_json_ampersand_kept: The flags leave the ampersand, so the textarea still decodes the entities.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~JSON_HEX_TAG | JSON_HEX_AMP~;
    $to = q~JSON_HEX_TAG~;
}
s/\Q$from\E/$to/;
