# W244_duplicate_out_of_the_order: a duplicate waits for the browser to order it.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~self::place_new_item($record, $oldid);~;
    $to = q~self::invalidate_items_cache($record->cmid);~;
}
s/\Q$from\E/$to/;
