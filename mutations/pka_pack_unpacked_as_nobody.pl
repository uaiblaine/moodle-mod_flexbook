# PKA_pack_unpacked_as_nobody: A pack unpacks as nobody's files.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$unpackedid, '/', $USER->id);~;
    $to = q~$unpackedid, '/');~;
}
s/\Q$from\E/$to/;
