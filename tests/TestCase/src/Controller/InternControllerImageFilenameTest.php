<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Admin\Controller\InternController;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Traits\LoginTrait;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\ServerRequest;
use ReflectionMethod;

class InternControllerImageFilenameTest extends AppTestCase
{

    use LoginTrait;

    public function setUp(): void
    {
        parent::setUp();
        $this->configRequest([
            'headers' => [
                'X_REQUESTED_WITH' => 'XMLHttpRequest',
            ]
        ]);
    }

    private function isValid(string $filename): bool
    {
        $controller = new InternController(new ServerRequest());
        $method = new ReflectionMethod($controller, 'checkImageFilename');
        try {
            $method->invoke($controller, $filename);
            return true;
        } catch (BadRequestException) {
            return false;
        }
    }

    public function testFilenames(): void
    {
        $this->assertTrue($this->isValid('/tmp/images/aB3dE5gH7j.jpg'));
        $this->assertTrue($this->isValid('/files/multiple/thumbs-800/07zcp4ih5h.png'));

        $this->assertFalse($this->isValid('/tmp/images/../../files/uploadify/users/1.jpg'));
        $this->assertFalse($this->isValid('/tmp/images/../images/abc.jpg'));
        $this->assertFalse($this->isValid('/files/uploadify/users/thumbs-150/1.jpg'));
        $this->assertFalse($this->isValid('/tmp/images/abc.php'));
        $this->assertFalse($this->isValid('/tmp/images/.jpg'));
        $this->assertFalse($this->isValid('/tmp/images/abc.jpg/x'));
        $this->assertFalse($this->isValid('abc.jpg'));
        $this->assertFalse($this->isValid(''));
    }

    public function testRotateImageWithForeignPathIsRejected(): void
    {
        $this->loginAsOrga();
        $this->post('/admin/intern/ajaxMiniUploadFormRotateImage', [
            'filename' => '/tmp/images/../../files/uploadify/users/1.jpg',
            'direction' => 'CW',
        ]);
        $this->assertResponseCode(400);
    }

    public function testSaveUploadedImageWithForeignPathIsRejected(): void
    {
        $this->loginAsOrga();
        $this->post('/admin/intern/ajaxMiniUploadFormSaveUploadedImage', [
            'uid' => 1,
            'objectType' => 'users',
            'filename' => '/tmp/images/../../files/uploadify/users/3.jpg',
        ]);
        $this->assertResponseCode(400);
    }

    public function testSaveUploadedImagesMultipleWithForeignPathIsRejected(): void
    {
        $photosTable = $this->getTableLocator()->get('Photos');
        $photoCountBefore = $photosTable->find()->count();
        $this->loginAsAdmin();
        $this->post('/admin/intern/ajaxMiniUploadFormSaveUploadedImagesMultiple', [
            'uid' => 4,
            'objectType' => 'posts',
            'files' => [
                [
                    'filename' => '/files/uploadify/users/thumbs-150/1.jpg',
                    'rank' => 1,
                    'text' => '',
                ],
            ],
        ]);
        $this->assertResponseCode(400);
        $this->assertSame($photoCountBefore, $photosTable->find()->count());
    }

}
