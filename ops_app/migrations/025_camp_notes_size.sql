-- Camp CRM notes are long running logs; give them room.
ALTER TABLE families MODIFY camp_notes MEDIUMTEXT NULL;
ALTER TABLE children MODIFY camp_notes MEDIUMTEXT NULL;
