# RSO_retry_learner_not_found: A learner named only by a retry entry is not found for their contexts.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~JOIN {flexbook_reconcile} r ON r.cmid = cm.id~;
    $to = q~JOIN {flexbook_reconcile} r ON r.cmid = -1~;
}
s/\Q$from\E/$to/;
