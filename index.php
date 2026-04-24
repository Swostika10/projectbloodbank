<?php
session_start(); // Start the session
require_once __DIR__ . '/includes/app_path.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blood Bank Management System - Home</title>
    <link href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_url('styles.css')); ?>"> 
</head>
<body>

    <?php include __DIR__ . '/includes/navigation.php'; ?>

    <div class="slider home-hero">
      <div class="text-title">
        <h2>DONATE BLOOD, SAVE LIFE</h2>
        <h1 style="color:white; padding-bottom: 20px;">YOUR DONATION CAN BRING SMILE AT OTHERS FACE</h1>
        <div class="hero-actions">
          <a href="<?php echo htmlspecialchars(app_url('request.php')); ?>" class="btn_2 banner_btn_1">Request Blood</a>
          <a href="<?php echo htmlspecialchars(app_url('donate.php')); ?>" class="btn_2 banner_btn_2">Donate Blood Now</a>
        </div>
      </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-6"> 
                <img src="<?php echo htmlspecialchars(app_url('images/iStock.jpg')); ?>" alt="Blood Bank Image" class="img-fluid" style="width=100%;">
                </div>
                <div class="col-md-6 px-5 py-5" style="align-content: center;"> 
                <h1 style="text-align: center; font-size: 50px; font-weight: 600; padding: 0% 20%;">Eliminate blood scarcity in <span style="color:red">NEPAL</span> </h1>
                <p style="padding:0% 4%; text-align:center;">donating your time to make an impact, your blood to save lives or your money to create a holistic blood management cycle.<br/>
                <a href="<?php echo htmlspecialchars(app_url('donate.php')); ?>" style="font-size: 24px; color:red;">Donate Now</a>
                 </p>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6" style="align-content: center;"> 
                <h1 style="text-align: left; font-size: 50px; font-weight: 600; padding: 0% 4%;"><span style="color:red">Why Online Blood Bank</span> </h1>
                <p style="padding:0% 4%; text-align:left;">Existing blood management system in Nepal is manual, cumbersome and inefficient. Most blood banks record the information on blood collection/supply manually in registers.
                <br/>
                Maintaining blood stock inventory is tedious with laborious back-office paperwork and managing information on availability and shortage of blood is a tall task.
                <br/>
                A social initiative for a smart, transparent and holistic blood management service from collection to supply.
                <br/>
                When it comes to blood, right information at the right time can be the answer to a life and death situation.<br/>
                 </p>
                </div>
                <div class="col-md-6 px-5 py-5" style="align-content: center;"> 
                <img src="<?php echo htmlspecialchars(app_url('images/whyhlb_image.png')); ?>" alt="Blood Bank Image" class="img-fluid" style="width=100%;">
                </div>
            </div>
        </div>
    </div>

    <section class="cta_part section_padding" style="padding:150px 0 !important;">
      <div class="container-fluid" style="background:none;">
        <div class="row justify-content-center">
          <div class="col-md-6"></div>
          <div class="col-md-6">
            <div class="cta_text text-center">
              <h2>Needed Blood?</h2>
              <p class="text-white pb-5">
                Fill in the form and send us your details.<br>Someone will get back to you asap. If
                it’s an emergency, <br>call us @ +977 9801230045 or msg us at
              </p>
              <a href="<?php echo htmlspecialchars(app_url('request.php')); ?>" class="btn_2 banner_btn_1 mx-3">Request Blood</a>
              <a href="<?php echo htmlspecialchars(app_url('donate.php')); ?>" class="btn_2 banner_btn_2">Donate Blood Now</a>
            </div>
          </div>
        </div>
      </div>
    </section>

    <?php require_once __DIR__ . '/includes/footer.php'; ?>
    <script src="https://code.jquery.com/jquery-3.5.1.slim.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
    <script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/js/bootstrap.min.js"></script>
</body>
</html>
