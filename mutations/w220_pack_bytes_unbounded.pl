# W220_pack_bytes_unbounded: a pack of any unpacked size is unpacked.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~count($entries) > $maxentries || $bytes > $maxbytes~;
    $to = q~count($entries) > $maxentries~;
}
s/\Q$from\E/$to/;
