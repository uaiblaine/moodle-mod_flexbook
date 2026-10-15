# AW_public_area_copied: the public area travels with a copy, an import and a pack again.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~const ITEM_FILEAREAS = ['content', 'itext1', 'itext2', 'itext3', 'asset'];~;
    $to = q~const ITEM_FILEAREAS = ['content', 'itext1', 'itext2', 'itext3', 'asset', 'public'];~;
}
s/\Q$from\E/$to/;
