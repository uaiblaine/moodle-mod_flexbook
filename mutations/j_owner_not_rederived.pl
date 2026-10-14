# J_owner_not_rederived: Deleting a record re-derives completion only for users who had logs.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if ($owner) {
            $userids = array_values(array_unique(array_merge($userids, [(int) $owner])));
        }
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
