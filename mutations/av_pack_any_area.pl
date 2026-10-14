# AV_pack_any_area: A pack writes into whatever area it names.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                if ($item->type !== 'contentbank' && !in_array($area, self::ITEM_FILEAREAS, true)) {~;
    $to = q~                if (false) {~;
}
s/\Q$from\E/$to/;
