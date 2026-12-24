# W219_pack_entries_unbounded: a pack of any number of files is unpacked.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~count($entries) > $maxentries || $bytes > $maxbytes~;
    $to = q~$bytes > $maxbytes~;
}
s/\Q$from\E/$to/;
