# Rà soát nghiệp vụ Nhà Kho ngày 02/12/2026

## Căn cứ và phạm vi

Đối chiếu bộ đặc tả V1 ban đầu trong thư mục clock_inventory_v1_docs, đặc biệt 01_PRODUCT_SPEC, 02_WORKFLOWS và 03_PERMISSIONS, với các thay đổi Chủ đã chốt trong cuộc trao đổi, mã Laravel lấy từ hosting và quyền thực tế trong database. Các con số dưới đây là thống kê đọc trực tiếp ngày 02/12. Bộ test chọn lọc trên bản làm việc đạt 30 bài, 352 xác nhận. Đây chưa phải nghiệm thu bốn tài khoản trên bốn iPhone, kiểm kê vật lý hay kiểm toán tiền.

Các quyết định mới hơn đặc tả gốc gồm chốt thẳng, giữ 1–7 ngày, chốt trước khi có đủ thông tin khách, hiển thị giá theo quyền, Spa dạng đánh dấu, một ảnh tải được tối đa 960 px, ghi chú theo sản phẩm, tiền mặt và tài khoản kinh doanh riêng. Hàng chờ giao có thể hiện ở bảng chung. Việc xem chi tiết khách và tiền vẫn cần quan hệ với đơn. “Luật” trong tài liệu này là quy tắc vận hành CRM.

## Hiện trạng có thể kiểm chứng

| Kiểm tra | Kết quả | Ý nghĩa vận hành |
|---|---:|---|
| Sản phẩm | 307 đang bán, 1 đã chốt | Quản lý theo từng chiếc và từng mã. Hai chiếc cùng tên máy vẫn có thể khác giá và tình trạng. |
| Có giá đăng / giá thu / giá nhập | 304 / 0 / 0 trên 308 | Dùng được giá đăng để tư vấn cho phần lớn kho. Chưa có cơ sở tự tính tiền phải nộp Chủ, lãi hay giá vốn. |
| Có lô / ảnh đại diện / số côn / số búa | 0 / 3 / 211 / 3 trên 308 | Sắp xếp theo ngày nhập chưa hữu ích cho kho hiện có. Ô trống là chưa có dữ liệu, không tương đương số 0. |
| Đơn, vận chuyển | 1 đơn đã chốt chưa có bước trên bảng đơn mới, 0 bản ghi giao | Cần kế toán đối chiếu đơn này trước khi đưa vào quy trình mới. Không suy diễn hàng đang ở kho chỉ từ trạng thái phần mềm. |
| Quỹ | 0/2 quỹ có số dư đầu kỳ, 0 phiếu sổ quỹ, 0 báo nộp, 0 phiếu nhập quỹ cũ, 0 đợt bàn giao Chủ | Cần lấy số dư thật tại cùng một mốc trước lần ghi quỹ đầu tiên. |
| Phân quyền và tự động hóa | 4 vai trò, chưa có tài khoản đặt ngoại lệ workflow; có dòng cron gọi lệnh nhả giữ | Quyền vai trò hiện tác động rộng. Có cấu hình cron chưa chứng minh từng lượt chạy thành công. |

## Quyền và công việc

| Vai trò | Quyền và giới hạn hiện có | Thiết kế công việc đề nghị |
|---|---|---|
| Chủ | Có quyền vai trò đầy đủ, cấp máy, sửa giá nhạy cảm, chuyển người phụ trách, cho hàng hoàn bán lại, xác nhận bàn giao Chủ theo luồng cũ. | Ưu tiên mục cần quyết định: hàng hoàn chờ kiểm, chênh lệch tiền, thay người phụ trách, xác nhận bàn giao. Khi ghi thay, lưu người nhập và người thực hiện thực tế. |
| Kế toán | Tạo lô, sản phẩm và ảnh; được sửa tám trường cơ bản theo cấu hình; được điền giá nhập/giá thu lần đầu; nhận tiền, lập/đảo phiếu, điều phối giao. | Mỗi ngày có danh sách cần hoàn thiện trước giao, tiền chờ nhận, số thiếu, hàng đã hoàn chưa hoàn tiền. Liên được ghi thay nhưng chỉ người thực nhận có quyền xác nhận khoản được giao cho mình. |
| Kinh doanh | Xem kho, giá đăng, giá thu; giữ/nhả của mình, chốt thẳng, lập đơn, chọn khách. Có quyền giao theo đơn mình, tra khách và cập nhật bảo dưỡng. Không có quyền vào sổ quỹ chung. | Mặc định hiện Hàng tôi giữ, Đơn tôi chốt, Tiền tôi đang giữ. Được ghi chú, báo nộp, giao trực tiếp và sửa thông tin giao trước bàn giao theo quyền. Khi kế toán chốt thay, doanh số vẫn thuộc người bán thực tế. |
| Vận chuyển | Có quyền bảng giao, cập nhật giao và thông báo; không có quyền kho, danh bạ hoặc sổ quỹ chung. Bảng đơn hiện cho thấy tóm tắt cả các giai đoạn ngoài chờ giao. | Tab đầu là Chuyến của tôi. Đơn được giao có tên, địa chỉ, số liên hệ, COD và phụ kiện phải bàn giao. Được ghi kết quả, báo giao thất bại, báo nộp, ghi chú chuyến; dữ liệu giá vốn, giá thu nội bộ và đơn đã bán của người khác nằm ngoài nhu cầu công việc. |

## Những điểm cần sửa theo thứ tự

**1. Thống nhất dòng tiền trước giao dịch thật đầu tiên.** CashJournal kết thúc đơn mới khi đã giao khách, số thực nhận bằng COD đã xác định và hết báo nộp chờ. FinanceService cũ nhập quỹ theo giá thu chụp tại lúc chốt rồi lập đợt bàn giao Chủ theo FundEntry. Đơn có board_stage được chặn ở luồng nhập quỹ cũ. Như vậy cơ chế chống ghi hai đường đã có, nhưng phiếu thu mới và đợt bàn giao Chủ cũ chưa nối liền. Cách tính cũ ép giá thu trống thành số 0. Chọn sổ quỹ mới làm nguồn số dư; giữ đợt bàn giao Chủ là nghiệp vụ riêng liên kết phiếu, có xác nhận, báo thiếu dữ liệu khi không tính được. Muốn chuyển quỹ hoặc rút tiền cho Chủ phải ghi đúng một biến động có đối ứng, tránh cộng doanh thu lần hai.

**2. Ghi riêng giá thỏa thuận, số phải thu khi giao và số thực nhận.** Giá đăng dùng để tư vấn; giá thu là mức kinh doanh phải quyết toán với Nhà Kho; giá bán thực tế thuộc dòng đơn; COD là tiền còn cần lấy của khách qua người giao. Ví dụ minh họa: bán 37 triệu, khách chuyển trước 5 triệu, giao hàng thu 32 triệu. Cần ghi được 5 triệu vào đúng quỹ và liên kết đơn, sau đó nhận 32 triệu. Nếu dùng COD 32 triệu làm trần mọi khoản thu của đơn, hệ thống không thể đồng thời ghi đúng cả hai khoản theo cách đó. Chỉ hoàn tất khi đã giao, số phải thanh toán được giải thích đầy đủ và tiền đã báo nộp được xử lý. Thiếu 200 nghìn phải thuộc một người hoặc một khoản đang đối soát, có lý do. Giá chưa biết, đơn miễn thu và khách đã trả đủ là ba tình huống khác nhau.

**3. Tách quyền kỹ thuật khỏi quyền tiền.** Bản thật cấp maintenance.manage cho kinh doanh. Cùng quyền đó kiểm soát cả lựa chọn người bảo dưỡng và đánh dấu đã thanh toán. Đề nghị người phụ trách được ghi việc kỹ thuật trong phạm vi sản phẩm được giao; Chủ/kế toán xác nhận tiền công. Nếu cần theo dõi chi phí, liên kết trạng thái đã trả với một phiếu chi hoặc một dòng trong đợt thanh toán nhiều chiếc. Một lần đánh dấu không được tự sinh thêm một khoản chi khi đã có chứng từ. Tương tự, một số kiểm tra đang dùng quyền xem giá nhập để suy ra quyền xem mọi sản phẩm hoặc đơn. Tách quyền xem toàn kho, xem mọi đơn và xem giá nhập trước khi cấp quyền chi tiết cho từng tài khoản.

**4. Hủy chốt trước khi giao, hoàn sau khi giao.** Đã có nhả tạm chốt, giao thất bại, nhận hàng hoàn và Chủ cho bán lại. Chưa thấy thao tác hủy đơn đã chốt trước giao trong các route rà soát. Nếu khách đổi ý trong lúc hàng vẫn nằm ở kho, kinh doanh chính, kế toán hoặc Chủ cần hủy có lý do; lưu đơn gốc và trả đúng chiếc về đang bán. Nếu đã nhận cọc, mở việc xử lý khoản cọc; nếu hàng đang đi đường, chỉ đưa về kho sau xác nhận nhận lại. Hiện thao tác hoàn trên bảng mới cập nhật toàn bộ dòng hàng. Với đơn hai đồng hồ và khách chỉ trả một, phải chọn từng mã, số tiền hoàn và phụ kiện đi kèm. Người bán và người đã giao được thông báo; chỉ Chủ mở bán lại sau kiểm.

**5. Phân phạm vi xem theo giai đoạn.** Cho toàn đội thấy tóm tắt Chờ giao đúng yêu cầu gần nhất. Bảng đơn mới hiện cũng truy vấn theo giai đoạn hoàn tất/hàng hoàn cho người có quyền xem giao, dù đã thu gọn chi tiết. Thu hẹp lịch sử sau giao về đơn mình bán/được giao. Cho vận chuyển ghi chú ở đơn hoặc từng chiếc trong chuyến rồi đưa vào lịch sử sản phẩm; route ghi chú sản phẩm hiện yêu cầu quyền kho nên vận chuyển mặc định chưa làm được. Tra khách khi chốt nên ưu tiên số điện thoại cụ thể; tìm gợi ý trả ít thông tin và chỉ tải địa chỉ cần khi chọn khách.

**6. Chuẩn hóa việc ghi thay và người nhận thông báo.** Luồng bàn giao mới đã lưu người nhập, người giao và người nhận; có chia phần thiếu và chống ghi lại phiếu. Mở rộng nguyên tắc này sang chốt thay và giao hàng. Hiện lúc tạo đơn, người bán là người đang đăng nhập; đổi người phụ trách là thao tác riêng của Chủ. Chọn người bán thực tế khi người có quyền ghi thay, lưu cả hai người. Sự kiện giữ, nhả, chốt và ghi chú gửi theo phạm vi xem; giao hàng gửi Chủ, người bán, người giao; bàn giao tiền gửi thêm người giao/nhận tiền; đổi thợ gửi người liên quan. Loại người thao tác và chống thông báo trùng nếu một người giữ nhiều vai. Đề nghị thông báo màn hình khóa chỉ hiện người thao tác, mã hàng, loại cập nhật. Hiện nội dung ghi chú có thể đi vào push, trong khi người dùng có thể ghi số điện thoại hoặc địa chỉ trong đó.

**7. Hoàn thiện dữ liệu đúng với từng chiếc.** Ưu tiên bổ sung ảnh theo mã và giá còn thiếu cho hàng sắp bán; giữ nguyên một ảnh private có thể tải về và giới hạn 960 px đã chốt. Với hàng cũ chưa xác minh lô, hiện “Chưa rõ lô”; chỉ ghép theo chứng từ hoặc xác nhận của người nhập, không gán một ngày giả cho cả 308 chiếc. Với hàng mới, kế toán chọn lô một lần khi nhập nhiều chiếc, mỗi chiếc nhận mã riêng. Số côn, số búa có giá trị khi biết; ẩn hai trường này với đèn, quạt hoặc loại hàng không phù hợp. Thông tin đáng thêm nhất cho vận chuyển là bộ phụ kiện theo từng mã, ví dụ quả lắc, chìa lên dây, tạ nếu có. Khi giao/hoàn đối chiếu đúng bộ. Chỉ yêu cầu ảnh bổ sung khi có hư hỏng hoặc tranh chấp và lưu như chứng từ sự kiện nếu Chủ chọn triển khai.

**8. Nâng độ tin cậy của bản phát hành.** Nguồn trên hosting về cấp máy đã từng khác bản workspace. Dùng một bản phát hành được định danh cho backend, frontend và migration; ghi nhận phiên bản, kiểm thử hồi quy trên database thử, đối chiếu trước triển khai. Với công việc theo giờ, hiển thị lần chạy nhả giữ thành công gần nhất cho Chủ. Trên iPhone, dùng các tab đã có và cho mỗi vai trò mở đúng danh sách cần làm; chưa cần thêm một dashboard tổng hợp.

## Nghiệm thu trước khi áp dụng luật mới

| Tình huống thử trên môi trường kiểm thử | Kết quả cần đạt |
|---|---|
| Hai nhân viên đồng thời giữ/chốt cùng một mã; giữ 7 ngày rồi hết hạn | Chỉ một thao tác thắng; nhả đúng một lần; người khác giữ được sau hạn. |
| Liên chốt thay Trường, sau đó bàn giao cho vận chuyển | Lịch sử ghi Liên, người bán là Trường; vận chuyển thấy đúng khách, COD và danh sách chiếc. |
| Khách chưa cung cấp địa chỉ khi chốt | Chốt được; trước khi xuất đi phải đủ thông tin theo hình thức giao. Khách lấy tại kho không phải nhập địa chỉ giao giả. |
| Kinh doanh sửa mô tả, đánh dấu đã thanh toán; vận chuyển xem khách ngoài chuyến | Máy chủ kiểm tra từng quyền và phạm vi. Tắt nút trên iPhone chỉ là phần hiển thị. |
| Đơn có cọc, nhận phần còn lại vào hai quỹ; hai máy cùng bấm xác nhận | Tổng thực thu đúng; mỗi phiếu vào quỹ một lần; khớp tiền mặt và sao kê riêng. |
| Trường báo 5 triệu, Liên nhận 4,8 triệu | Ghi thu 4,8 triệu, giữ 200 nghìn chờ đối soát; người đề nghị, người thực nộp và người nhận truy được. |
| Đơn hai chiếc, trả một chiếc thiếu chìa | Chỉ chiếc đó về chờ kiểm, chiếc kia vẫn đã bán; có người xử lý thiếu phụ kiện và khoản hoàn. |
| Tài khoản nhận nhiều vai trong một sự kiện, dùng hai thiết bị nối tiếp | Mỗi người nhận đúng phạm vi; người nhập không tự nhận push; máy bị thu hồi không đọc được dữ liệu mới. |

## Thứ tự vận hành đề nghị

1. Trước khi nhập quỹ thật: Liên và Chủ xác minh đơn cũ, chốt số dư ban đầu của hai quỹ, thống nhất giá thu so với COD, xử lý quy tắc giá trống và tách quyền xác nhận thanh toán.
2. Trước khi mở rộng cho đội giao: hủy trước giao, chốt thay, nhập bổ sung thông tin khách, bàn giao theo mã và giới hạn phạm vi đơn.
3. Khi đã có giao dịch để đối chiếu: báo cáo tiền đang ở ai, đối soát theo ngày/quỹ, hoàn từng chiếc, chi phí bảo dưỡng theo thợ và kết quả theo lô có đủ giá vốn. Không công bố lợi nhuận khi căn cứ giá vốn còn thiếu.

## Nguồn đối chiếu

- Tài liệu gốc trong workspace: clock_inventory_v1_docs/docs/01_PRODUCT_SPEC.md, 02_WORKFLOWS.md, 03_PERMISSIONS.md, 04_MOBILE_UX.md, 06_ACCEPTANCE_TESTS.md; các yêu cầu cập nhật của Chủ trong cuộc trao đổi.
- Backend production: routes/api.php, ProductPricingPolicy, ProductFieldAccess, ProductSearch, ReservationService, OrderService, DeliveryService, FinanceService, CashJournal, NotificationRouter, ReturnService, ProductController và OrderBoardController.
- Viện Bảo tồn Canada mô tả vai trò của tình trạng máy, vỏ và bộ tạ phù hợp đối với đồng hồ cổ. Đây là cơ sở tham khảo cho đề xuất kiểm phụ kiện theo chiếc. [Basic care – Clocks and watches](https://www.canada.ca/en/conservation-institute/services/care-objects/industrial-collections/basic-care-clocks-watches.html)
- Mô tả dịch vụ COD của UPS giúp đối chiếu hai thời điểm thu tiền của người nhận và chuyển tiền cho người gửi. Điều kiện thương mại của từng hãng Nhà Kho dùng cần đối chiếu riêng. [UPS – Shipment, Parcel, and Pallet Options](https://www.ups.com/worldshiphelp/WSA/ENG/mergedProjects/CORE/Codes/Shipment_and_Package_Options.htm)
