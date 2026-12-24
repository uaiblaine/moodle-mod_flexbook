# W211_grades_by_instance_id: the progress is looked up by the instance id.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$params = ['cmid' => $cm->id];~;
    $to = q~$params = ['cmid' => $moduleinstance->id];~;
}
s/\Q$from\E/$to/;
