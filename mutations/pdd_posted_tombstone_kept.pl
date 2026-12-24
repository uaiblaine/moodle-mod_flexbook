# PDD_posted_tombstone_kept: A posted deleted flag and clear time are stored with the detail.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        unset($detail->deleted, $detail->timedeleted, $detail->xpOverridden, $detail->overriddenXp);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
