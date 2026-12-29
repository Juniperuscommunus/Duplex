package main
import("image";"image/color";"math";"testing")
func TestFanartMatchesCoverGeometryAndColours(t *testing.T){
 src:=image.NewRGBA(image.Rect(0,0,37,71));for y:=0;y<71;y++{for x:=0;x<37;x++{src.SetRGBA(x,y,color.RGBA{uint8(x*6),uint8(y*3),uint8((x+y)*2),255})}}
 for _,size:=range [][2]int{{96,54},{19,11},{37,71}}{fast:=resizeFanart(src,size[0],size[1]);ref:=resizeMask(src,size[0],size[1],0,"cover");for y:=0;y<size[1];y++{for x:=0;x<size[0];x++{r,g,b,a:=fast.At(x,y).RGBA();rr,gg,bb,aa:=ref.At(x,y).RGBA();for _,d:=range []int{int(r)-int(rr),int(g)-int(gg),int(b)-int(bb),int(a)-int(aa)}{if d>257||d< -257{t.Fatalf("fanart geometry/colour changed at %d,%d",x,y)}}}}}
}
func TestTransparentFanartRetainsAlpha(t *testing.T){src:=image.NewNRGBA(image.Rect(0,0,3,7));src.SetNRGBA(1,3,color.NRGBA{200,80,40,128});out:=resizeFanart(src,9,21);r,g,b,a:=out.At(4,10).RGBA();rr,gg,bb,aa:=resizeMask(src,9,21,0,"cover").At(4,10).RGBA();if r!=rr||g!=gg||b!=bb||a!=aa{t.Fatal("transparent fanart changed")}}
func TestDarkTitleRetainsAccentAndAlpha(t *testing.T){
 mark:=image.NewNRGBA(image.Rect(0,0,10,1));for x:=0;x<9;x++{mark.SetNRGBA(x,0,color.NRGBA{0,0,0,128})};mark.SetNRGBA(9,0,color.NRGBA{180,20,10,255});ensureTitleContrast(mark)
 if p:=mark.NRGBAAt(0,0);p.R<200||p.A!=128{t.Fatal("dark lettering must be legible without changing its alpha")};if p:=mark.NRGBAAt(9,0);p.R!=180||p.G!=20||p.B!=10{t.Fatal("coloured title accent changed")}
}
func TestBrightTitleIsUnchanged(t *testing.T){mark:=image.NewNRGBA(image.Rect(0,0,1,1));c:=color.NRGBA{220,210,190,170};mark.SetNRGBA(0,0,c);ensureTitleContrast(mark);if mark.NRGBAAt(0,0)!=c{t.Fatal("bright title changed")}}
func TestCircleKeepsColorAndTransparency(t *testing.T){
 src:=image.NewNRGBA(image.Rect(0,0,20,30));for y:=0;y<30;y++{for x:=0;x<20;x++{src.SetNRGBA(x,y,color.NRGBA{190,80,40,255})}}
 out:=resizeMask(src,166,166,83,"portrait");if out.NRGBAAt(0,0).A!=0||out.NRGBAAt(83,83)!=(color.NRGBA{190,80,40,255}){t.Fatal("wrong mask or color")};area:=0.0;soft:=0
 for y:=0;y<166;y++{for x:=0;x<166;x++{a:=out.NRGBAAt(x,y).A;area+=float64(a)/255;if a>0&&a<255{soft++};if a!=out.NRGBAAt(165-x,y).A||a!=out.NRGBAAt(x,165-y).A{t.Fatal("asymmetric mask")}}}
 if soft<400||math.Abs(area-math.Pi*83*83)>3{t.Fatal("mask must have smooth subpixel coverage")}
}
func TestRoundCoverAndSourceAlpha(t *testing.T){
 src:=image.NewNRGBA(image.Rect(0,0,10,10));for y:=0;y<10;y++{for x:=0;x<10;x++{src.SetNRGBA(x,y,color.NRGBA{240,100,50,128})}}
 out:=resizeMask(src,195,292,16,"stretch");if out.NRGBAAt(0,0).A!=0||out.NRGBAAt(97,100)!=(color.NRGBA{240,100,50,128}){t.Fatal("source alpha/color lost")};if out.NRGBAAt(97,0).A!=128{t.Fatal("flat edge was clipped")}
}

func TestCoverUsesActualSourceAspect(t *testing.T){
 src:=image.NewNRGBA(image.Rect(0,0,100,200));for y:=0;y<200;y++{for x:=0;x<100;x++{src.SetNRGBA(x,y,color.NRGBA{uint8(x),uint8(y),0,255})}}
 out:=resizeMask(src,100,100,0,"cover");a:=out.NRGBAAt(25,25);b:=out.NRGBAAt(75,75);if a.R!=25||a.G!=75||b.R!=75||b.G!=125{t.Fatalf("cover distorted source: %v %v",a,b)}
 square:=image.NewNRGBA(image.Rect(0,0,100,100));for y:=0;y<100;y++{for x:=0;x<100;x++{square.SetNRGBA(x,y,color.NRGBA{uint8(x),uint8(y),0,255})}}
 out=resizeMask(square,100,100,50,"portrait");a=out.NRGBAAt(50,50);if a.R!=50||a.G!=50{t.Fatalf("square portrait stretched: %v",a)}
}
