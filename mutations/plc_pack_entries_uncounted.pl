# PLC_pack_entries_uncounted: The bytes of a pack are counted but not its entries.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~count($entries) > $maxentries || ~;
    $to = q~~;
}
s/\Q$from\E/$to/;
