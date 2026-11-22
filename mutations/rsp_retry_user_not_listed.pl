# RSP_retry_user_not_listed: A learner named only by a retry entry is not listed in the activity.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~JOIN {flexbook_reconcile} d ON d.cmid = cm.id~;
    $to = q~JOIN {flexbook_reconcile} d ON d.cmid = -1~;
}
s/\Q$from\E/$to/;
