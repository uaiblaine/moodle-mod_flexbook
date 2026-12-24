# J_owner_not_rederived: Deleting a record re-derives completion only for users who had logs.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                $userids[] = $owners[$recordid]->userid;~;
    $to = q~                $recordid = $recordid;~;
}
s/\Q$from\E/$to/;
