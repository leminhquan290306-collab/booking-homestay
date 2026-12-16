ALTER TABLE room_images
ADD COLUMN image_data MEDIUMBLOB NULL AFTER image_url,
ADD COLUMN image_mime VARCHAR(50) NULL AFTER image_data;
