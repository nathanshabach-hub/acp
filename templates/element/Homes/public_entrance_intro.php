<div class="entrance-intro">
    <svg class="entrance-orbit" viewBox="0 0 400 400" aria-hidden="true" focusable="false">
        <circle class="entrance-orbit-ring entrance-orbit-ring-outer" cx="200" cy="200" r="180" />
        <circle class="entrance-orbit-ring entrance-orbit-ring-middle" cx="200" cy="200" r="145" />
        <circle class="entrance-orbit-ring entrance-orbit-ring-inner" cx="200" cy="200" r="110" />
        <circle class="entrance-orbit-ring entrance-orbit-ring-core" cx="200" cy="200" r="75" />
    </svg>
    <div class="entrance-intro-copy">
        <p class="entrance-kicker">A.C.E. Student Convention</p>
        <?php if ($entrancePage === 'conventions') { ?>
            <h1 id="entrance-heading">Where else can one week <em>last a lifetime?</em></h1>
            <p class="entrance-intro-description">Students come together to compete, perform and share what they’ve learned through:</p>
            <div class="entrance-categories" aria-label="Convention categories">
                <span><i class="fa fa-star" aria-hidden="true"></i> Academics</span>
                <span><i class="fa fa-clock-o" aria-hidden="true"></i> Sports &amp; Athletics</span>
                <span><i class="fa fa-ellipsis-v" aria-hidden="true"></i> Exhibits</span>
                <span><i class="fa fa-star" aria-hidden="true"></i> Platform</span>
                <span><i class="fa fa-book" aria-hidden="true"></i> Scripture</span>
            </div>
        <?php } elseif ($entrancePage === 'login') { ?>
            <p class="entrance-intro-title">Where else can one week <em>last a lifetime?</em></p>
            <p class="entrance-intro-description">Access your convention workspace as a school, supervisor, student or judge.</p>
        <?php } else { ?>
            <p class="entrance-intro-title">Help students <em>do their best.</em></p>
            <p class="entrance-intro-description">Volunteer as a convention judge and share your experience with students.</p>
        <?php } ?>
    </div>
</div>
