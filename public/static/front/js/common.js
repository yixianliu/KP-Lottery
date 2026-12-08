$(function() {
    $(window).scroll(function() {
        if ($(window).scrollTop() >= 50) {
            $('#back-to-top').fadeIn(300)
        } else {
            $('#back-to-top').fadeOut(300)
        }
    });
    $('.stop').click(function() {
        $('html,body').animate({
            scrollTop: '0px'
        }, 300)
    })
});
document.writeln('<div id="back-to-top"><a class="stop" href="javascript:;"><span></span></a></div>');

$(".icon-menu").bind("click", function() {
    $('.icon-menu').toggleClass('icon-menu-on');
    if (($(".mask").hasClass("show")) && $(".nav").hasClass("show")) {
        $(".nav").removeClass("show");
        $(".mask").removeClass("show");
        $("body").removeClass("filex")
    } else {
        $(".nav").addClass("show");
        $(".mask").addClass("show");
        $("body").addClass("filex")
    }
});
$(".mask").bind("click", function() {
    $('.icon-menu').removeClass('icon-menu-on');
    $(".nav").removeClass("show");
    $(".mask").removeClass("show");
    $("body").removeClass("filex")
});
if ($(".nav ul li").length > 12) {
    $(".nav ul").find("li:gt(11)").hide();
    $(".nav ul").find("li:last").after("<div class='open'>展开</div>");
    $(".open").click(function() {
        $(this).parent().find("li:gt(11)").slideToggle();
        $(".open").hide()
    })
}

function ShowAlert(notice) {
    $(".alert").text(notice).show();
    setTimeout(function() {
        $(".alert").hide(100)
    }, 2000)
};

function randArticle() {
    let as = $(".list-box-ul").children("li");
    url = $(as[Math.floor(Math.random() * as.length)]).children("a").first().attr("href");
    if (url == '' || url == window.location.href) {
        self.location.href = $("#typelink").attr('href')
    } else {
        self.location.href = url
    }
};


function ReverseTime() {
    var dateTimeStamp = new Date($("#pubdate").html()).getTime();
    var minute = 1000 * 60;
    var hour = minute * 60;
    var day = hour * 24;
    var week = day * 7;
    var halfamonth = day * 15;
    var month = day * 30;
    var year = day * 365;
    var now = new Date().getTime();
    var diffValue = now - dateTimeStamp;
    if (diffValue < 0) {
        return
    }
    var minC = diffValue / minute;
    var hourC = diffValue / hour;
    var dayC = diffValue / day;
    var weekC = diffValue / week;
    var monthC = diffValue / month;
    var yearC = diffValue / year;
    var result;
    if (yearC >= 1) {
        result = "发表于" + parseInt(yearC) + "年前"
    } else if (monthC >= 1 && monthC <= 12) {
        result = "发表于" + parseInt(monthC) + "月前"
    } else if (weekC >= 1 && weekC <= 4) {
        result = "发表于" + parseInt(weekC) + "周前"
    } else if (dayC >= 1 && dayC <= 7) {
        result = "发表于" + parseInt(dayC) + "天前"
    } else if (hourC >= 1 && hourC <= 24) {
        result = "发表于" + parseInt(hourC) + "小时前"
    } else if (minC >= 1 && minC <= 60) {
        result = "发表于" + parseInt(minC) + "分钟前"
    } else if (diffValue >= 0 && diffValue <= minute) {
        result = "刚刚发表"
    } else {
        var datetime = new Date();
        datetime.setTime(dateTimeStamp);
        var Nyear = datetime.getFullYear();
        var Nmonth = datetime.getMonth() + 1 < 10 ? "0" + (datetime.getMonth() + 1) : datetime.getMonth() + 1;
        var Ndate = datetime.getDate() < 10 ? "0" + datetime.getDate() : datetime.getDate();
        var Nhour = datetime.getHours() < 10 ? "0" + datetime.getHours() : datetime.getHours();
        var Nminute = datetime.getMinutes() < 10 ? "0" + datetime.getMinutes() : datetime.getMinutes();
        var Nsecond = datetime.getSeconds() < 10 ? "0" + datetime.getSeconds() : datetime.getSeconds();
        result = Nyear + "-" + Nmonth + "-" + Ndate
    }
    $('#pubdate').html(result)
}

if ($('.article').length) {
    ReverseTime();
    var $articleContent = $(".content"),
        articleFullHeight = $articleContent.height(),
        $articleMore = $(".more-content"),
        $articleMoreText = $(".more-content-text"),
        $articleMoreMask = $(".more-content-mask"),
        articleCollapsedHeight = 800,
        articleIsExpanded = false;

    function updateArticleToggleText() {
        var currentHeight = $articleContent.height();
        var remain = parseInt((articleFullHeight - currentHeight) / articleFullHeight * 100);
        if (remain <= 0) {
            $articleMoreText.html("收起");
        } else {
            $articleMoreText.html("点击展开全文，剩余" + remain + "%未阅读");
        }
    }

    function initArticleToggle() {
        if (articleFullHeight <= articleCollapsedHeight) {
            $articleMore.hide();
            return;
        }
        $articleContent.height(articleCollapsedHeight);
        updateArticleToggleText();
        $articleMoreText.click(function() {
            if (articleIsExpanded) {
                $articleContent.height(articleCollapsedHeight);
                articleIsExpanded = false;
                updateArticleToggleText();
                $articleMoreMask.show();
                $articleMore.removeClass('expanded');
            } else {
                $articleContent.height("auto");
                articleIsExpanded = true;
                $articleMoreText.html("收起");
                $articleMoreMask.hide();
                $articleMore.addClass('expanded');
            }
        });
    }

    $articleContent.length && initArticleToggle()
}