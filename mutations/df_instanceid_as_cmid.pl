# DF_instanceid_as_cmid: --instanceid is used as the course module id it is not.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$cmids = [(int) $cm->id];~;
    $to = q~$cmids = [$instanceid];~;
}
s/\Q$from\E/$to/;
