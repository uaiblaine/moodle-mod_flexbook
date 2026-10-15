# BE_pack_number_range_unchecked: a number out of range for its column's precision is passed to the insert.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        return abs(round((float) $value, $scale)) < 10 ** ($length - $scale);~;
    $to = q~        return true;~;
}
s/\Q$from\E/$to/;
