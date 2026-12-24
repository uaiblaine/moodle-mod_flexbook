# W210_backfill_on_every_save: every settings save recomputes the class.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if ($oldgrademax <= 0 && $moduleinstance->grade > 0) {~;
    $to = q~if ($moduleinstance->grade > 0) {~;
}
s/\Q$from\E/$to/;
