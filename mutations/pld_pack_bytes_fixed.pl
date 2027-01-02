# PLD_pack_bytes_fixed: The byte limit does not follow the size of the pack.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~max(500 * 1024 * 1024, 10 * $packsize)~;
    $to = q~500 * 1024 * 1024~;
}
s/\Q$from\E/$to/;
