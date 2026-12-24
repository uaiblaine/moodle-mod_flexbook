# W234_list_read_as_array: the player writes its map into the array it read.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~Array.isArray(stored)~;
    $to = q~false~;
}
s/\Q$from\E/$to/;
