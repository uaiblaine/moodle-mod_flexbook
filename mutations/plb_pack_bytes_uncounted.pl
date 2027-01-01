# PLB_pack_bytes_uncounted: The entries of a pack are counted but not their bytes.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~ || $bytes > $maxbytes~;
    $to = q~~;
}
s/\Q$from\E/$to/;
