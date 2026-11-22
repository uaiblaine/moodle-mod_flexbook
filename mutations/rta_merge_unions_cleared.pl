# RTA_merge_unions_cleared: The merge puts a cleared interaction back in the union.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$items = array_map('strval', array_keys(array_diff_key($items, $cleared)));~;
    $to = q~$items = array_map('strval', array_keys($items));~;
}
s/\Q$from\E/$to/;
