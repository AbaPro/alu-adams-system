<?php
// Attachments on any record. Access is checked per entity type using the 'attachments' rules other modules declare.
return [
    'key' => 'files',
    'name' => 'Files',
    'order' => 940,
    'routes' => [
        ['POST', '/files/upload',      'FileController@upload',   'auth', 'files.upload'],
        ['GET',  '/files/{id}',        'FileController@download', 'auth', 'files.download'],
        ['POST', '/files/{id}/delete', 'FileController@destroy',  'auth', 'files.delete'],
    ],
    'setting_groups' => [
        'uploads' => ['label' => 'Uploads & storage', 'icon' => 'cloud-upload'],
    ],
    'settings' => [
        'uploads.max_mb' => ['group' => 'uploads', 'type' => 'int', 'default' => 20, 'min' => 1, 'label' => 'Maximum file size (MB)',
            'help' => 'The server PHP limit (upload_max_filesize) must be at least this.'],
        'uploads.allowed_types' => ['group' => 'uploads', 'type' => 'list', 'label' => 'Allowed file extensions',
            'default' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'xlsx', 'xls', 'csv', 'docx', 'doc', 'dwg', 'dxf', 'zip']],
        'storage.driver' => ['group' => 'uploads', 'type' => 'select', 'default' => 'local', 'label' => 'Storage for new uploads',
            'options' => ['local' => 'Server disk', 's3' => 'Amazon S3 / compatible'], 'help' => 'Existing files stay where they were uploaded.'],
        'storage.s3.bucket' => ['group' => 'uploads', 'type' => 'string', 'default' => '', 'label' => 'S3 bucket'],
        'storage.s3.region' => ['group' => 'uploads', 'type' => 'string', 'default' => '', 'label' => 'S3 region'],
        'storage.s3.endpoint' => ['group' => 'uploads', 'type' => 'string', 'default' => '', 'label' => 'S3 endpoint (optional)', 'help' => 'Only for S3-compatible providers (Wasabi, R2…).'],
        'storage.s3.prefix' => ['group' => 'uploads', 'type' => 'string', 'default' => '', 'label' => 'S3 path prefix (optional)'],
        'storage.s3.key' => ['group' => 'uploads', 'type' => 'secret', 'default' => '', 'label' => 'S3 access key'],
        'storage.s3.secret' => ['group' => 'uploads', 'type' => 'secret', 'default' => '', 'label' => 'S3 secret key'],
    ],
];
