# W206_deletion_open_to_learners: every learner may delete their progress, whatever the activity offers.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$allowdeleteprogress = !$caneditreport && util::own_progress_deletion_allowed($cm, (int) $USER->id);~;
    $to = q~$allowdeleteprogress = true;~;
}
s/\Q$from\E/$to/;
