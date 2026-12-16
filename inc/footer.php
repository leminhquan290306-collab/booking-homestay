<footer class="bg-dark text-white mt-5 pt-5 pb-3">
    <div class="container">

        <div class="row g-4">

            <div class="col-lg-4 col-md-6">
                <h4 class="fw-bold mb-3">
                    <i class="bi bi-house-heart-fill text-warning"></i>
                    Booking Homestay
                </h4>

                <p class="text-white-50">
                    Nền tảng tìm kiếm và đặt phòng homestay trực tuyến.
                    Khám phá những nơi lưu trú tuyệt vời cho hành trình
                    tiếp theo của bạn.
                </p>
            </div>

            <div class="col-lg-2 col-md-6">
                <h5 class="fw-bold mb-3">Khám phá</h5>

                <ul class="list-unstyled">
                    <li class="mb-2">
                        <a href="<?= $rootPrefix ?>index.php"
                           class="text-white-50 text-decoration-none">
                            Trang chủ
                        </a>
                    </li>

                    <li class="mb-2">
                        <a href="<?= $rootPrefix ?>tim-kiem.php"
                           class="text-white-50 text-decoration-none">
                            Tìm homestay
                        </a>
                    </li>

                    <li class="mb-2">
                        <a href="<?= $rootPrefix ?>tai-khoan.php"
                           class="text-white-50 text-decoration-none">
                            Tài khoản
                        </a>
                    </li>
                </ul>
            </div>

            <div class="col-lg-3 col-md-6">
                <h5 class="fw-bold mb-3">Hỗ trợ</h5>

                <ul class="list-unstyled text-white-50">
                    <li class="mb-2">
                        <i class="bi bi-envelope me-2"></i>
                        support@bookinghomestay.com
                    </li>

                    <li class="mb-2">
                        <i class="bi bi-telephone me-2"></i>
                        0123 456 789
                    </li>

                    <li class="mb-2">
                        <i class="bi bi-geo-alt me-2"></i>
                        Việt Nam
                    </li>
                </ul>
            </div>

            <div class="col-lg-3 col-md-6">
                <h5 class="fw-bold mb-3">Theo dõi chúng tôi</h5>

                <div class="d-flex gap-3 fs-4">
                    <a href="#" class="text-white">
                        <i class="bi bi-facebook"></i>
                    </a>

                    <a href="#" class="text-white">
                        <i class="bi bi-instagram"></i>
                    </a>

                    <a href="#" class="text-white">
                        <i class="bi bi-tiktok"></i>
                    </a>
                </div>
            </div>

        </div>

        <hr class="border-secondary mt-4">

        <div class="text-center text-white-50">
            <p class="mb-0">
                © <?= date('Y') ?> Booking Homestay.
                All rights reserved.
            </p>
        </div>

    </div>
</footer>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script src="<?= $rootPrefix ?>js/main.js"></script>

</body>
</html>
