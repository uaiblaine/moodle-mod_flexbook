# LOWB_clear_accepts_foreign_item: a staff clear accepts an existing interaction of another activity.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            self::require_item_in_context($itemid, $context);
            return;~;
    $to = q~            return;~;
}
s/\Q$from\E/$to/;
