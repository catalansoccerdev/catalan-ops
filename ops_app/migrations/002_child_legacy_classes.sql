-- Keep the class list from the 6B children export so enrolments can be matched once classes are imported
ALTER TABLE children ADD COLUMN legacy_classes TEXT NULL;
